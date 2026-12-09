<?php

use ByJG\ApiTools\Base\Schema;
use ByJG\Config\DependencyInjection as DI;
use ByJG\Config\Param;
use ByJG\Gluo\Http\Application;
use ByJG\JwtWrapper\JwtWrapper;
use ByJG\RestServer\Middleware\CorsMiddleware;
use ByJG\RestServer\Middleware\JwtMiddleware;
use ByJG\RestServer\Route\CompiledRouteList;
use ByJG\RestServer\Route\RouteListInterface;
use ByJG\RestServer\Server;
use Psr\Log\LoggerInterface;

return [

    // OpenAPI Configuration
    // `php gluo openapi` writes public/docs/openapi.json from the controller attributes, and compiles it into
    // generated/: the routes (routes.php) and the spec as a PHP array (openapi.php). OPcache keeps them in memory,
    // so a request does not read openapi.json. How the routes are compiled (the output processors) is in
    // gluo-core's BaseScripts::getOpenApiRouteList(), which builder/Scripts.php can override.
    RouteListInterface::class => DI::bind(CompiledRouteList::class)
        ->withConstructorArgs([
            __DIR__ . '/../../generated/routes.php'
        ])
        ->toSingleton(),

    Schema::class => DI::bind(Schema::class)
        ->withFactoryMethod('fromFile', [__DIR__ . '/../../generated/openapi.php'])
        ->toSingleton(),

    // Middleware Configuration
    JwtMiddleware::class => DI::bind(JwtMiddleware::class)
        ->withConstructorArgs([
            Param::get(JwtWrapper::class)
        ])
        ->toSingleton(),

    CorsMiddleware::class => DI::bind(CorsMiddleware::class)
        ->withNoConstructor()
        ->withMethodCall("withCorsOrigins", [Param::get("CORS_SERVER_LIST")])  // Required to enable CORS
        // ->withMethodCall("withAcceptCorsMethods", [[/* list of methods */]])     // Optional. Default all methods. Don't need to pass 'OPTIONS'
        // ->withMethodCall("withAcceptCorsHeaders", [[/* list of headers */]])     // Optional. Default all headers
        ->toSingleton(),

    // HTTP Request Handler
    Server::class => DI::bind(Server::class)
        ->withConstructorArgs([
            Param::get(LoggerInterface::class)
        ])
        ->withMethodCall("withMiddleware", [Param::get(JwtMiddleware::class)])
        ->withMethodCall("withMiddleware", [Param::get(CorsMiddleware::class)])
        // Resolve route controllers from the container, so they can declare their
        // dependencies in the constructor. Controllers are registered in 07-controllers.php.
        // Param::container() resolves to the container itself; do not use
        // Config::getContainer() here, as it is not yet available while this file is read.
        ->withMethodCall("withContainer", [Param::container()])
//        ->withMethodCall("withDetailedErrorHandler", [])
        ->toSingleton(),

    // HTTP entry point (public/app.php): the Server and the routes above, for every request
    Application::class => DI::bind(Application::class)
        ->withInjectedConstructor()
        ->toSingleton(),

];
