---
sidebar_position: 340
title: Request Lifecycle
---

# Request Lifecycle

This page traces the path of a single HTTP request from the moment it arrives at the web server until a JSON response is sent back to the client.

## Overview

Every request is handled in-process without a separate HTTP dispatcher process. The entry point is `public/app.php`, and the entire stack runs inside PHP. This lifecycle covers the API half of the monorepo (the repository root); the optional Vite SPA in `frontend/` (served by byjg/static-httpserver on port 7080) is just another client that calls these same endpoints over JWT — see the [Frontend guide](../guides/frontend.md).

```mermaid
sequenceDiagram
    participant Client
    participant app.php
    participant Config
    participant CompiledRouteList
    participant Middleware
    participant Controller
    participant Service
    participant Response

    Client->>app.php: HTTP Request
    app.php->>Config: Bootstrap (APP_ENV)
    Config-->>app.php: DI container ready
    app.php->>CompiledRouteList: Load generated/routes.php
    CompiledRouteList-->>app.php: Route table
    app.php->>Middleware: JwtMiddleware (parse token)
    Middleware->>Middleware: CorsMiddleware
    Middleware->>Controller: Route matched → dispatch
    Controller->>Controller: #[RequireAuthenticated] check
    Controller->>Controller: #[RequireRole] check
    Controller->>Controller: #[ValidateRequest] check
    Controller->>Service: Business logic call
    Service-->>Controller: Result model
    Controller->>Response: HttpResponse::write(model)
    Response->>Response: JsonOutputProcessor serializes
    Response-->>Client: HTTP JSON Response
```

## Step-by-Step Breakdown

### 1. Entry Point — `public/app.php`

The web server (nginx/Apache/built-in) directs all requests to `public/app.php`. This file:

1. Loads the Composer autoloader.
2. Gets the `ByJG\Gluo\Http\Application` from `Config::get()` and calls its `handle()`; byjg/config initializes itself on that first use, from the `APP_ENV` environment variable. The `Application` is bound in `config/dev/03-api.php`, with the `Server` and the route list (`CompiledRouteList`) injected.

**Persistent workers.** A runtime that keeps PHP in memory between requests (RoadRunner, Swoole, a CLI worker) gets the `Application` once and calls `handle($request)` with each request as a PSR-7 `ServerRequestInterface`, because `php://input` is not the request body there. For that request, `handle()` also renders RestServer's HTTP errors (404, 401, 422...), which PHP-FPM leaves to the exception handler RestServer registers.

### 2. Config Bootstrap

`config/ConfigBootstrap.php` defines the environment hierarchy (`dev → test`, `dev → staging → prod`). The DI container is built lazily from the numbered config files (`01-infrastructure.php` … `07-controllers.php`) inside the active environment's folder.

### 3. Route Loading — `CompiledRouteList`

`CompiledRouteList` loads `generated/routes.php`, which `php gluo openapi` compiles from `public/docs/openapi.json`: the routes and the dispatcher's data, as arrays that OPcache keeps in memory, so a request neither parses the spec nor builds the dispatcher. Each `operationId` value in the spec encodes the target class and method name, so no separate routing configuration is needed. `#[ValidateRequest]` reads the spec the same way, from `generated/openapi.php`.

### 4. Middleware Stack

Before the controller is called, two middleware layers run in the order `config/dev/03-api.php` adds them:

- **JwtMiddleware** – Extracts and decodes the `Authorization: Bearer <token>` header. A valid token populates the request attribute `jwt.data` with the `userid`, `name`, and `role` claims. An absent or invalid token does **not** immediately reject the request here; rejection happens in attribute processing.
- **CorsMiddleware** – Adds `Access-Control-*` response headers based on the `CORS_SERVER_LIST` config value (split from `CORS_SERVERS` in `credentials.env`).

### 5. Attribute Processing (inside the controller method)

PHP attribute annotations on the target controller method are evaluated in this order:

1. **`#[RequireAuthenticated]`** – Throws `Error401Exception` if no valid token was found by JwtMiddleware.
2. **`#[RequireRole]`** – Throws `Error403Exception` if the authenticated user's role does not match the required role.
3. **`#[ValidateRequest]`** – Validates the request body against the OpenAPI schema. Throws `Error400Exception` on schema violations. On success, the validated payload is available via `ValidateRequest::getPayload()`.

### 6. Controller Method Execution

The matched controller method runs with `HttpRequest` and `HttpResponse` injected. Controllers are intentionally thin — 3–4 lines — and delegate all business logic to a Service injected in their constructor (the controller is built by the DI container, see `config/dev/07-controllers.php`).

### 7. Response Serialization

`HttpResponse::write($model)` hands the return value to the route's output processor. A route
whose response declares `application/json` gets `JsonOutputProcessor`; a route whose response
declares no content gets the default, `JsonCleanOutputProcessor` (see `getOpenApiRouteList()`).
The processor:

- Converts model objects to arrays using getter reflection.
- Keeps `null` values (`JsonOutputProcessor`) or strips them (`JsonCleanOutputProcessor`, the "clean" part).
- Encodes the result as JSON and writes it to the PSR-7 response body.

The HTTP status code defaults to `200`. Unhandled exceptions are caught by the framework's error handler, which maps known exception classes (e.g., `Error404Exception`) to the appropriate HTTP status codes.

## Related Documentation

- [OpenAPI Integration](openapi-integration.md) - How the spec file drives routing
- [REST Controllers](../guides/rest-controllers.md) - Defining routes and attributes
- [Dependency Injection](dependency-injection.md) - How the DI container is bootstrapped
- [Authentication](../guides/authentication.md) - JWT flow details
- [Frontend (Vite)](../guides/frontend.md) - The optional SPA that consumes these endpoints
