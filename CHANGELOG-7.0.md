# Changelog - Version 7.0

## Breaking Changes

- **The starter is `byjg/gluo`, and its framework code is the `byjg/gluo-core` package.** It was
  `byjg/rest-reference-architecture`, with the attributes, `BaseRepository`, `BaseService`, the `Oa*`
  traits, `JwtContext`, `OpenApiContext`, `FakeApiRequester`, `builder/BaseScripts.php` and the codegen
  templates in the project. They now come from gluo-core, under `ByJG\Gluo\*`
  (`ByJG\Gluo\Attribute\RequireAuthenticated`, `ByJG\Gluo\Repository\BaseRepository`,
  `ByJG\Gluo\Util\JwtContext`, ...), and `LoginController`, `User`, `UserProperties`,
  `config/ConfigBootstrap.php`, `builder/Scripts.php` and `tests/Controller/BaseApiTestCase.php` extend
  its base classes. A project created from 6.x requires `byjg/gluo-core`, deletes its own copies and
  changes the `use` statements. See gluo-core's changelog.

- **`src/Rest/` is `src/Controller/`**, and the classes end in `Controller` (`Login` is
  `LoginController`, `Sample` is `SampleController`); the tests are in `tests/Controller/`.

- byjg/restserver 7.0 renames the request accessors: `$request->param()` is `$request->attribute()`
  (path parameters and the JWT data) and `$request->get()` is `$request->query()`.

- `config/dev/01-infrastructure.php` builds the driver with `Factory::getDbInstance()`.
  `getDbRelationalInstance()` is removed from byjg/anydataset-db 7.0, and since the configuration names
  the method as a string, a project fails only when the container builds the driver. Make the same
  change in the project.

- The enums of the 7.0 libraries have PascalCase cases: `Relation::Equal`, not `Relation::EQUAL`
  (byjg/anydataset), and the same for the other enums a project uses.

- **Passwords are hashed with bcrypt.** `User` uses `PasswordBcryptMapper`, and the `password` column
  is `VARCHAR(255)` (it was `char(40)`, a SHA-1 hash). A SHA-1 hash of an older database still logs in
  and is replaced with a bcrypt hash at login, so a project widens its `password` column with a
  migration before it updates. `UsersRepository` checks the password rules itself, not only
  `UsersService`.

- `config/dev/03-api.php` builds the OpenAPI `Schema` with `Schema::fromFile()`. It used
  `Schema::getInstance()`, which byjg/swagger-test 7.0 removes (deprecated since 6.0): a project
  created from an earlier template fails every API test with
  `class ByJG\ApiTools\Base\Schema does not have a method "getInstance"` once it updates. Make
  the same change in the project:

  ```php
  Schema::class => DI::bind(Schema::class)
      ->withFactoryMethod('fromFile', [__DIR__ . '/../../public/docs/openapi.json'])
      ->toSingleton(),
  ```

  `fromFile()` exists since swagger-test 6.0, so the change can be made before updating. The
  template now passes `generated/openapi.php` instead (see "The routes and the spec are compiled
  into `generated/`" below).

- byjg/swagger-test 7.0 also removes `assertRequest()` (deprecated since 6.0), the former name of
  `sendRequest()`. The template's tests already use `sendRequest()`; a project's own test that calls
  `$this->assertRequest($request)` must call `$this->sendRequest($request)`.

- **`PUT` takes the key from the path:** `PUT /project/{id}`, `PUT /task/{id}` and `PUT /note/{id}`,
  like `GET` (and `DELETE /note/{id}`). Before, it was `PUT /project` with the key in the body. The body is the
  same as the `POST`'s, the writable fields only; a key in the body is refused with 400. A client
  of the API, and a project's own controllers generated before this change, have to move. See
  gluo-core's changelog for the controller change, and use
  `$this->service->update($request->attribute('id'), ValidateRequest::getPayload())`:
  `BaseService::update()` now takes the key as its first argument.

## Changes

- **A created project versions its `composer.lock`.** The template repository still leaves its own lock out
  (`create-project` resolves the latest versions), but the installer removes that rule from the new project's
  `.gitignore` (the block `# >>> template` … `# <<< template`): an application commits its lock, so its builds and
  its Docker image install what was tested.

- **The routes and the spec are compiled into `generated/`.** `php gluo openapi` also writes `generated/routes.php`
  (the routing table, loaded by byjg/restserver's `CompiledRouteList`) and `generated/openapi.php` (the spec as a
  PHP array, read by `#[ValidateRequest]`), and `openapi:check` fails when they are out of date: commit them with
  `openapi.json`. `config/dev/03-api.php` binds `RouteListInterface` to `CompiledRouteList` and `Schema` to
  `generated/openapi.php`. OPcache keeps them in memory, so a request no longer parses `openapi.json` (~390 us for
  the routes, ~160 us for the validation) nor builds the dispatcher. The route cache (`OpenApiRouteList::withCache()`)
  is gone; how the routes are compiled (the output processors) is gluo-core's `BaseScripts::getOpenApiRouteList()`,
  which `builder/Scripts.php` can override.
  The Docker image copies `generated/`.
- **The container is cached as PHP files.** `config/ConfigBootstrap.php` caches `staging` and `prod` with
  byjg/cache-engine's `PhpFileCacheEngine` (system temp dir, files `0600`) instead of `FileSystemCacheEngine`:
  OPcache keeps the cached container in memory, ~300 us less per request.

- **`public/app.php` uses gluo-core's `Application`.** It was a class `App` declaring what to
  handle; it is now `Config::get(Application::class)->handle();`, with `Application` bound in
  `config/dev/03-api.php`. `Application::handle()` also takes a PSR-7 request, so a persistent worker
  (RoadRunner, Swoole, a CLI worker) can get the `Application` once and serve every request with it.
  An existing project updates `public/app.php`, binds the routes as `RouteListInterface::class`
  (it was `OpenApiRouteList::class`; the `Application` and the API tests get them by that key) and
  adds the binding:

  ```php
  Application::class => DI::bind(Application::class)
      ->withInjectedConstructor()
      ->toSingleton(),
  ```
- **The agent skill is `gluo-developer`, published instead of copied.** It was `dev-guide`, copied
  into every new project, where it stayed as it was on the day the project was created. The source
  is still `.claude/skills/gluo-developer/` in this repository; it is published with the
  documentation, at https://opensource.byjg.com/docs/ai/agent-skills/gluo-developer, and in the ByJG plugin
  catalog (`byjg/skills`). `create-project` now removes `.claude/skills/` and writes a
  `.claude/settings.json` that declares the catalog and enables `gluo-developer@byjg`, so Claude
  Code offers the skill once the project folder is trusted. Other agents install it with
  `npx skills add byjg/skills --skill gluo-developer`. A project created before this change
  can delete its `.claude/skills/dev-guide/`, add the same `.claude/settings.json`, and rename
  `dev-guide` to `gluo-developer` in its `.claude/CLAUDE.md`.

- **The database server is the `gluo-database` service, in `docker-compose.database.yml`.** It was
  `mysql-container` (`postgres-container` for PostgreSQL) in `docker-compose.yml`, with fixed
  `container_name`s (`resttest`, `mysql-container`) that made every project created from the
  template claim the same names: a second project could not start while another one's containers
  existed, even stopped. Now `docker-compose.yml` holds the API and the frontend and includes
  `docker-compose.database.yml`, which holds the server of the database chosen (none for SQLite).
  Compose names the containers after the project (`<project>-rest-1`). Use
  `docker compose exec rest ...` instead of `docker exec resttest ...`.

- **No `/etc/hosts` entry for the database.** `config/dev` and `config/test` connected to
  `mysql-container`, which the commands run on the host (`php gluo`, `php gluo test`) only reached
  with `127.0.0.1  mysql-container` in `/etc/hosts`. They now connect to `127.0.0.1`, the published
  port, and the `rest` service sets `DBDRIVER_CONNECTION` to `gluo-database` for the app in the
  container. The tests always use the test database: `tests/bootstrap.php` keeps the server of a
  `DBDRIVER_CONNECTION` set in the environment and replaces its database with the test one (it
  ignores a SQLite one: the test file of `config/test` applies), so they
  run on the host, in the `rest` container (`docker compose exec rest php gluo test`) or in a CI job
  that sets the variable, and never on the dev database.

- **`composer create-project` no longer creates a git repository.** The installer ran `git init`
  and made an "Initial commit", so a project created inside an existing repository (a monorepo,
  a demo with several apps) got a nested `.git` to remove by hand. Run `git init` yourself when
  the project is a repository of its own. The installer no longer asks for the git user name and
  email, and no longer needs git; `git_user_name` and `git_user_email` in `setup.json` are
  ignored.

- **`composer create-project` no longer leaves the starter's changelogs in the new
  project.** `CHANGELOG-*.md` are the history of this starter, not of the project being
  created, so the installer removes them, as it already did with `docs/`.
- **`?orderBy=` works on the list endpoints, and `?filter=` is gone.** The example
  controllers (`Project`, `Task`, `Note`) documented both parameters and applied neither.
  `orderBy` is now applied through `ByJG\Gluo\Util\OrderBy::fromQueryString()`, which only
  accepts fields of the model (`?orderBy=name desc,id`; anything else is a 400). `filter`
  was removed from the OpenAPI attributes because it never had a defined format. See
  [Filtering and Ordering](docs/guides/repository-advanced.md#filtering-and-ordering).

- **The frontend is published over HTTPS too.** `docker-compose.yml` now maps
  `7443:8443` on the `frontend` service, so the SPA answers on https://localhost:7443
  with the self-signed certificate `byjg/static-httpserver` generates at start. HTTP on
  `:7080` is unchanged. See [Frontend](docs/guides/frontend.md#https).

- **`php gluo` is the command-line entry point.** It replaces the Composer scripts for the
  framework tasks and runs your own commands by a short name:

  | New | Was |
  |---|---|
  | `php gluo --env=dev migrate:update` | `composer migrate -- --env=dev update` |
  | `php gluo --env=dev codegen:all --table=product --save` | `composer codegen -- --env=dev --table=product all --save` |
  | `php gluo openapi` | `composer openapi` |
  | `php gluo terminal` | `composer terminal` |
  | `php gluo test` | `composer test` |
  | `php gluo user:cleanup 30` | `scriptify run "\\MyApp\\Service\\MaintenanceService::cleanOldRecords" --arg 30` |

  The Composer scripts remain as aliases that call `php gluo`, so existing pipelines keep
  working. Project commands are declared in the new `src/Command/Commands.php`, a
  `ByJG\Scriptify\CommandProvider` that the `gluo` script passes to the launcher, with
  class references (`PaymentCommands::class`) instead of strings. They run with the Gluo
  container, so a command's class gets its constructor dependencies.
  `php gluo list --check` validates every command without running it, and
  `php gluo --env=prod install <command>` installs one as a system service.
  See [The gluo Command](docs/reference/gluo-cli.md).

  `Builder\Scripts` lost its static Composer entry points (`migrate`, `codeGenerator`,
  `genOpenApiDocs`, `checkOpenApi`); the `run*` methods the launcher calls are unchanged.

- **The config cache is set in `config/ConfigBootstrap.php`.** `byjg/gluo-core` no longer
  caches the resolved container for staging and prod; the template now does it in
  `configureDefinition()`, with `PhpFileCacheEngine` (see "The container is cached as PHP files"
  above). Change it there if your deploy needs another cache (see
  [Environment-Specific Caching](docs/guides/configuration.md#5-environment-specific-caching)).
- **`composer create-project` no longer copies `docs/` into the new project.** The copy
  was frozen at creation time while `byjg/gluo-core` keeps updating through
  `composer update`, so it drifted out of date. The project now gets a short
  `README.md` with a quick start, the common commands and links to the online
  documentation at https://opensource.byjg.com/docs/php/gluo/. The `.claude/skills/` are
  not copied either: see the `gluo-developer` entry above.
- **The test namespace is `Tests\`, not `Test\`.** `composer.json` maps `Tests\` to `tests/`,
  the classes under `tests/` and the documentation follow, and `byjg/gluo-core` generates new
  tests in `Tests\Controller`. A project created from an earlier template keeps working as it
  is; rename its namespace when you want the generated tests to match.

- **The example lists page and sort.** The projects screen pages (`page`, `size`) and sorts
  by name through the API, with a new `Pagination` component in
  `frontend/src/components/ui.jsx`. It used to show only the first 50 projects.
- **`GET /project/{projectId}/task`** returns a project's tasks, filtered by the database
  (`TaskService::getByProjectId()`). The project screen used to load the first 50 tasks of
  every project and filter them in the browser, so tasks disappeared once there were more.
- **The examples are what codegen writes now:** `maxLength` and, for required text,
  `minLength: 1` on `project.name`, `task.title` and `note.body`, and a test per entity that
  sends invalid bodies to the server.
- **`public/docs/openapi.json` is OpenAPI 3.1.**
- **Every save is validated against the model's OpenAPI schema, not only requests.** `Project`,
  `Task` and `Note` declare `validator: SchemaValidator::class` in their table attribute, so a
  `save()` from a command, a queue consumer or a service is held to the same rules as
  `#[ValidateRequest]` and fails with the same 400. Their keys, and Note's computed `bodyLength`
  and `days`, are marked `readOnly`: the server generates them. See
  [OpenAPI Integration](docs/concepts/openapi-integration.md#the-schema-validates-every-save).
- **`Note` uses Gluo's `ActiveRecord` trait**, and its controller calls `Note::getOrFail($id)` instead
  of `Note::get($id)` followed by a null check, in `GET`, `PUT` and `DELETE`. A missing record is a 404
  named after the model in both patterns: `"Note not found"`, `"Project not found"` (it was
  `"Id not found"` in the Repository pattern). See [Traits](docs/reference/traits.md#activerecord-trait).

- **The examples are `Project`, `Task` and `Note`, and the starter can be full-stack.** They replace
  `Dummy`, `DummyHex` and `DummyActiveRecord`: `Project` (Repository, int key), `Task` (Repository,
  UUID key) and `Note` (ActiveRecord, with a binary foreign key to `task`, a database virtual column, a
  computed field and soft delete). `ProfileController` (`GET`/`PUT /profile`, with a `language`
  property in `users_property`) is new. The installer asks *Install Frontend*: an optional React 19 +
  Vite 6 + Tailwind 4 app in `frontend/` (login, password reset, dashboard, profile), served on :7080.
  See [Frontend](docs/guides/frontend.md).
- **Controllers get their dependencies through the constructor.** The `Server` binding in
  `config/dev/03-api.php` calls `withContainer(Param::container())`, and the new
  `config/dev/07-controllers.php` autowires the controller namespace with `Autowire::rule()`, so a
  controller declares its services in the constructor instead of calling `Config::get()` in each
  method. A project's existing controllers keep working.
- **The API reference at `/docs/` is Scalar** instead of Swagger UI, with a byjg/webrequest PHP sample
  for each operation.
- MySQL projects and the CI use the `mysql:8.4` image (8.0 reached its end of life).

## Bug Fixes

- The Docker image copied the `gluo` script and `composer.json` "for the migration script", but not
  `db/`, so `php gluo migrate:update` in the image had no migrations to run. It now copies
  `db/` (a local SQLite database file in it stays out, through `.dockerignore`).

- A project created with `db_schema` `sqlite` or `postgres` did not work: only the connection
  string changed. Now:
  - the project gets the SQL and the server of its database. The template keeps them in
    `.db-dialects/<mysql|postgres|sqlite>/` (`db/` and `docker-compose.yml`); the installer writes
    the set chosen to `db/` and `docker-compose.database.yml` and removes `.db-dialects/`, so a
    project keeps one `db/base.sql`, one `db/migrations/` and one database server (none for
    SQLite);
  - a SQLite database is a file under `db/`, `sqlite://{__ROOT__}/db/<name>.sqlite`, which works on
    the host and in Docker (it was `sqlite:///<name>`, a file at the filesystem root), and
    `*.sqlite` is ignored by git;
  - the staging and prod placeholder connections use the scheme of the database chosen;
  - the questions use the user of the database chosen (`root`, `postgres`),
    and SQLite is not asked for a host, user or password.

  The installer offers `mysql`, `postgres` and `sqlite`. `sqlsrv` is no longer offered: a project
  created with it could not run its migrations. The create-project CI job runs every database.
  This needs, from the libraries: byjg/anydataset-db (the `postgres://` alias), byjg/migration
  (`postgres://` migrations), byjg/micro-orm (an empty key and "now" on PostgreSQL), byjg/authuser
  (user properties on PostgreSQL) and byjg/gluo-core (`BaseApiTestCase` picking the database).

- An unattended setup that could not read its answers fell back to the questions, and so
  created the project with the default answers: a `SETUP_JSON` naming a file that is not there
  (a Composer running in a container sees only the directories mounted into it), or a
  `setup.json` that is not valid JSON. Both now stop the setup with an error naming the file.
- A Composer running in a container (a dockerised `composer`) warned that Docker is not
  installed and waited for ENTER, because the container has no `docker` command. Inside a
  container the setup now says Docker could not be checked, and goes on.
- A new project kept the starter's own `composer.json` description ("Run `composer
  create-project byjg/gluo` …", with the project's name in it). It is now
  "A PHP REST API built with Gluo."

- The installer rewrites `byjg/gluo` to the project's composer name wherever the template names
  itself, and some comments about the framework said `byjg/gluo` where they meant
  `byjg/gluo-core`: a new project got `BaseUser (acme/shop)` in `src/Model/User.php`, and the same
  in `LoginController.php`. Those comments now name `byjg/gluo-core`, which the rewrite leaves
  alone.

- `src/Generator/UuidSeedGenerator.php` is removed. Nothing in the template used it, and it ran
  the MySQL-only `SELECT hex(uuid_to_bin(uuid()))`. `TableUuidPKAttribute` generates UUID keys;
  for a seed function of your own, return `HexUuidLiteral::forDatabase($executor, HexUuidLiteral::v7())`.

- `composer create-project` wrote the package name twice when the chosen name started
  with `byjg/gluo` (`byjg/gluo-shop` became `byjg/gluo-shop-shop` in `composer.json`).
  The installer now replaces only the template's exact name. Names with any other vendor
  or prefix were never affected.

- `User` and `Task` used micro-orm's `TableMySqlUuidPKAttribute`, which asked MySQL for
  `uuid_to_bin(uuid())`, so every insert into `users` or `task` failed on any other database.
  They now use `TableUuidPKAttribute`, which generates a version 7 UUID in PHP. A project created
  from an earlier template keeps working on MySQL; replace the attribute to run it elsewhere.
- The installer accepted only PHP 8.3, 8.4 and 8.5, although the project supports 8.6. It now
  accepts `8.6` too (interactive prompt and `php_version` in `setup.json`).
- A Composer running where there is no Node (a dockerised `composer`, the create-project CI job)
  ended with a warning that the frontend dependencies were NOT installed, although the frontend
  image installs them when `docker compose up` builds it. Without npm/bun the installer now
  prints a note instead; the warning stays for npm/bun being there and failing.
- `http://localhost:8080/docs` redirected to `http://localhost/docs/`, without the port: nginx
  in the container listens on 80 and does not know the published 8080. The redirect is now
  relative (`absolute_redirect off`), to `/docs/` on the same host and port.
- `docker compose up --wait` returned before MySQL or PostgreSQL accepted connections: the
  `gluo-database` service had no healthcheck. Tests run right after it failed with
  `MySQL server has gone away`, most often on the first start, while the image initializes the
  database. The service now has one (`mysqladmin ping` / `pg_isready`, over TCP). A project created
  from an earlier template can add the same `healthcheck` to its `docker-compose.database.yml`.
- The mailer in `config/dev/06-external.php` (also used by staging and prod) registered only the
  Mailgun and FakeSender wrappers, while the `credentials.env` of those environments set
  `EMAIL_CONNECTION=smtp://...`: sending an email (e.g. a password reset) threw
  `ProtocolNotRegisteredException`. `PHPMailerWrapper` (`smtp://`, `tls://`, `ssl://`) is now
  registered too. A project created from an earlier template can add
  `MailerFactory::registerMailer(PHPMailerWrapper::class);` to the same binding.

## Requirements

- PHP 8.3, 8.4, 8.5 and 8.6 are now supported: `"php": ">=8.3 <8.7"`.
  The previous `<8.6` upper bound excluded PHP 8.6, since `<8.6` is exclusive.
- The Docker image is based on `byjg/php:8.5-fpm-nginx-2026.11` (was `2026.06`). The installer
  replaces the PHP version in that tag, and `2026.06` was never published for 8.6; `2026.11`
  exists for 8.3, 8.4, 8.5 and 8.6. `2026.11` ships nginx 1.30.7, which fixes CVE-2026-123633
  and CVE-2026-123007 (HTTP/2); `2026.10` has nginx 1.30.6.

### ByJG dependencies

- `byjg/gluo-core` is now `^7.0`.
- `byjg/scriptify` is now `^7.0`.

## Toolchain

- PHPUnit updated to `^12.5`.
- Psalm is installed as `psalm/phar` instead of `vimeo/psalm`.

  `vimeo/psalm` lists the PHP versions it supports and no published release includes
  8.6, so as a dev dependency it made `composer install` fail on the 8.6 build job
  before any test ran. `psalm/phar` requires only `php ^8.2` and bundles its own
  dependencies, so it installs on every PHP version in the matrix and cannot conflict
  with the project's. Psalm itself still refuses to *run* on 8.6, which is why the
  Psalm job uses 8.5. `composer psalm` runs it.

- PHPUnit 13 is deliberately **not** used. It requires PHP `>=8.4.1`, breaking the
  8.3 floor.

## Continuous Integration

- The build matrix now includes PHP 8.6.
- The Psalm job runs on PHP 8.5.

## Housekeeping

- In this repository, `docker-compose.yml`, `docker-compose.database.yml`, `db/base.sql` and
  `db/migrations/` are no longer versioned: `php gluo --env=dev db:dialect <mysql|postgres|sqlite>`
  writes them from `.db-dialects/`, the only place to change them. The command and
  `.db-dialects/` are removed from a created project. The CI runs the command before the tests and
  before building the image.
- `phpunit.xml.dist` renamed to `phpunit.xml`.
- `.vscode/launch.json` is removed, and `.vscode` is ignored by git.
