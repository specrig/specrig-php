# specrig for PHP

A harness for a Laravel or Symfony service developed specification first: the
cases are written and approved before the code, and the code is changed until
they pass. A service is whatever its own bootstrap builds — a web API, a consumer,
a queue worker, a schedule, a console command a CronJob runs — and usually several
of them in one application.

**Status: built.** Everything below runs green on two samples — `shop`, a Laravel
API over Postgres with queued jobs and a RabbitMQ consumer, and `reminders`, a
Symfony service over Postgres and Redis with Messenger, a schedule, a command and
a RabbitMQ consumer. [docs/design.md](docs/design.md) has what each part is built
from and why; what every specrig stack agrees on — the records, the modes, the
text of `specrig.md` and `specrig/` — is the
[specrig protocol](https://github.com/specrig/protocol), whose modes and
`specrig.md` and `specrig/` parts are copied into
[packages/specrig/protocol/](packages/specrig/protocol).

- **The service runs as it ships.** A case boots the application its own
  `bootstrap/app.php` or `Kernel` builds, in production mode: the real container,
  a real database in a container. Only the edges are replaced.
- **It is driven the way production drives it.** A request through its own HTTP
  kernel, an event routed by the service's own bindings to its own consumer, a job
  run as its worker runs it, a command through its own console. Work the service
  queues runs when a step runs the worker.
- **Neighbours are stood in for by their contract.** Every origin the service
  calls is named in `tests/internal/Harness.php`. Every client the framework
  builds — Laravel's `Http`, Symfony's `HttpClientInterface` and its scoped
  clients — reaches a stand-in. A step declares what a neighbour answers; the
  answer and every request the service sends are checked against the neighbour's
  OpenAPI document. A request to an origin the harness does not name, a call no
  step answered, or anything the contract does not allow fails the case. A client
  the service builds by hand is refused by the harness's proxy before anything
  leaves. What the service publishes is recorded.
- **What a case may replace is granted.** Beyond the stand-ins, a case replaces a
  service of the container only if the harness grants its type; any other
  replacement fails the step, naming the type.
- **Every setting the service reads is answered.** The harness points the
  service's environment variables at the stand-ins and the resources, unsets
  every other one the code reads, and a check fails the boot when the code needs a
  variable that neither the harness nor the service's shipped defaults answer.
- **Two records in specrig's format.** `tests/surface.yaml` is what the code can
  serve, consume, publish and call, read from the code. `tests/flows.yaml` is
  what the cases make the service send, step by step. `specrig-flows` reads them
  beside the project's other services' records as one system: one binary for
  every stack, from [specrig-go's releases](https://github.com/specrig/specrig-go#a-projects-flows),
  with no Go needed.
- **A protocol for the people and agents who write the cases.** `init` writes
  `specrig.md`, which holds an agent to the order: cases, approval, then code, and
  each step's own text under `specrig/`; one line in the service's `AGENTS.md`
  brings `specrig.md` in, and `specrig agents` rewrites them.

## Ways in and out

| way in | a step drives it with | named in the records |
|---|---|---|
| an HTTP route | `$harness->http()->get(...)` | `http GET /orders/{id}` |
| an event | `$harness->bus->deliver($routingKey, $body)` | `event invoices.paid` |
| a job | `$harness->run(SendReminders::class)` | `command SendReminders` |
| what the service queued | `$harness->work()` | `command InvoiceOrder` |
| a command | `$harness->command('app:remind', ...$args)` | `command app:remind` |

| way out | in a case |
|---|---|
| a neighbour over HTTP | a stand-in, checked by the neighbour's contract |
| an event | the bus stand-in, which records it |
| a database, a cache | a resource: the real system, in a container |
| a queue | the harness's own, which keeps what was queued for `work()` |
| anything else — mail, object storage, a vendor's SDK | a granted seam |

## Packages

| package | what it is |
|---|---|
| `specrig/specrig` | the core, independent of the framework: the records, the contract check, the stand-ins, the proxy, the gate, the Postgres, MySQL, SQLite and Redis resources, the RabbitMQ stand-in, the Behat extension, the surface pass, and `vendor/bin/specrig` — `init`, `surface`, `agents`, and `rules` of the protocol's rules/1 |
| `specrig/laravel` | the harness for Laravel 12 and 13 |
| `specrig/symfony` | the harness for Symfony 7.4 and 8 |

PHP 8.2 and up; Behat 3.34 and up, or 4.

## Getting started

In the service's directory:

```bash
composer require --dev specrig/laravel
```

or `specrig/symfony`, then:

```bash
vendor/bin/specrig init --backend billing=BILLING_URL --contract billing=../docs/billing.yaml
```

`init` reads what the service is from its code, through the same pass as
`surface`: the environment variables it reads, the routing keys it binds, the
packages it uses. `--backend` names a neighbour the service calls over HTTP and
the variable that holds its address; a variable the code does not read is
refused, with the list of those it does, and a service that calls out with no
`--backend` is refused, naming the calls. The database becomes a resource of its
kind — Laravel's `DB_CONNECTION` in `.env.example`, `pgsql`, `mysql` or `sqlite`,
Symfony's `DATABASE_URL` in `.env`, `postgres…://`, `mysql://` or `sqlite://`:
a `Postgres`, a `Mysql` or a `Sqlite` —; MariaDB, Laravel's `mariadb` or a Symfony
`serverVersion` that names it, gets none, since it is not tried. Redis becomes a `Redis` where Laravel's `.env.example` puts a
store, the queue or the session on it or Symfony reads `REDIS_URL`, and
php-amqplib a `Bus` on the variable that names RabbitMQ or AMQP; the console
commands that bind a queue go into `running()`. Laravel gets an `APP_KEY` of its
own and the `DB_CONNECTION` its database is on; a Symfony setting the code needs and `.env` does not ship becomes a constant
the harness answers empty.

| option | |
|---|---|
| `--backend <name>[=<setting>]` | an HTTP neighbour and the variable that points at it; repeatable |
| `--contract <name>=<path>` | its OpenAPI document, from the service's directory |
| `--failure <name>=<schema>` | the schema of a 5xx it may answer on any route |
| `--service <name>` | the service's name in its records; the package's name by default |

`init` writes no file that exists, save `specrig.md`, those under `specrig/` and
the line an `AGENTS.md` lacks. It writes:

| file | who changes it |
|---|---|
| `tests/internal/Harness.php` | whoever owns the platform: a new origin, a resource, a grant, a consumer kept running |
| `tests/behat.php`, the rest of `tests/internal/` | nobody, as a rule |
| `tests/internal/boot.feature` | nobody: the case that boots the service with no step of its own |
| `tests/features/` | the cases |
| `tests/steps/` | the steps |
| `specrig.yaml`, naming the tool the plugin asks | whoever owns the platform: an area, a client's neighbour |
| `AGENTS.md`, and `CLAUDE.md` linked to it; to an `AGENTS.md` there already, the line that brings `specrig.md` in | whoever owns the platform: what the service is for |
| `specrig.md`, and `specrig/spec.md`, `specrig/redgreen.md` and `specrig/audit.md` beside it | nobody: `specrig agents` rewrites them |

and `tests/surface.yaml` and `tests/checks.yaml`, and adds `behat/behat`,
`webmozart/assert` and the harness to `require-dev` — `composer update` with
them is the one step left, and `init` prints it. It maps the tests' namespace
`Internal\` and `Steps\` to `tests/internal/` and `tests/steps/` in
`autoload-dev`: PSR-4 alone would look for `tests/Internal/` and `tests/Steps/`,
which on Linux are other directories.

Then:

```bash
php vendor/bin/specrig surface
```

```bash
php vendor/bin/specrig agents
```

```bash
php vendor/bin/behat -c tests/behat.php
```

The first rewrites `tests/surface.yaml` and `tests/checks.yaml` from the code, the
second `specrig.md` and `specrig/` from `specrig.yaml`, and the third runs the
suite and writes `tests/flows.yaml`. How and where they run — a `Makefile`,
Composer scripts, CI — is the project's. The `agents` command fails while
`AGENTS.md` does not bring `specrig.md` in, or still carries Rule #11 from before
there was one.

They run on the PHP and Composer the service is developed with, so an IDE runs and
debugs the same suite. That PHP needs what the service needs, and `pdo_pgsql` for
a `Postgres`, `pdo_mysql` for a `Mysql`, `pdo_sqlite` for a `Sqlite`, `sockets` for
php-amqplib. The resources start in Docker from the
suite's own process, through the Docker socket: `DOCKER_HOST`, else where Docker
Desktop, OrbStack, Colima or Rancher Desktop put it.

For CI or a machine without PHP, `tests/internal/Dockerfile` builds an image with
PHP 8.4, unless `composer.json` pins another with `~`, and the extensions it and its
lock require. Run in it, the suite needs the repository the service lives in at its
own path, so a contract at the repository's root is there, and the host's Docker
socket for the resources:

```bash
REPO="$(git rev-parse --show-toplevel)"
docker build -t shop-specrig tests/internal
docker run --rm -v "$REPO:$REPO" -v /var/run/docker.sock:/var/run/docker.sock \
  -e TESTCONTAINERS_HOST_OVERRIDE=host.docker.internal --add-host=host.docker.internal:host-gateway \
  -w "$PWD" shop-specrig sh -c 'composer install --no-interaction --quiet && php vendor/bin/behat -c tests/behat.php'
```

The packages are not published yet. From a checkout of this repository, `init`
run as

```bash
php ../specrig-php/packages/specrig/bin/specrig init . --backend billing=BILLING_URL
```

adds the checkout's `packages/*` as a path repository and asks for `@dev`; an image
run then needs the checkout mounted at its own path too.

## Writing a case

A case is a scenario in `tests/features/`:

```gherkin
Feature: Reminders

  Scenario: A customer whose invoice is overdue is reminded
    Given billing holds an unpaid invoice of 120 for order 7, due yesterday
    And billing accepts reminders
    When the reminders run
    And the worker runs
    Then billing is asked to remind the customer of 120 for order 7
    And the reminder of 120 for order 7 is announced
```

A step no class defines leaves the case undefined, and Behat names it. A steps
class in `tests/steps/` takes the harness in its constructor, and every class
there is a context of every suite with no line in `tests/behat.php`:

```php
final class Reminders implements Context
{
    public function __construct(private readonly Harness $harness)
    {
    }

    #[Given('billing holds an unpaid invoice of :amount for order :order, due :when')]
    public function unpaid(int $amount, int $order, string $when): void
    {
        $this->harness->billing->replyTo('GET', '/invoices', ['status' => 'unpaid'], 200, [
            ['order' => $order, 'amount' => $amount, 'dueOn' => date('Y-m-d', strtotime($when))],
        ]);
    }

    #[Given('billing accepts reminders')]
    public function accepts(): void
    {
        $this->harness->billing->reply('POST', '/reminders', 202);
    }

    #[When('the reminders run')]
    public function run(): void
    {
        $this->harness->run(SendReminders::class);
    }

    #[When('the worker runs')]
    public function work(): void
    {
        foreach ($this->harness->work() as $worked) {
            Assert::false($worked->failed(), "{$worked->job}: {$worked->error?->getMessage()}");
        }
    }

    #[Then('billing is asked to remind the customer of :amount for order :order')]
    public function reminded(int $amount, int $order): void
    {
        $requests = $this->harness->billing->requests('POST', '/reminders');
        Assert::count($requests, 1);
        Assert::same($requests[0]->body(), ['order' => $order, 'amount' => $amount]);
    }
}
```

Assertions are `Webmozart\Assert\Assert`: PHPUnit's need PHPUnit's runner to fail
with a message, and Behat is not it.

| | |
|---|---|
| `$harness-><backend>->reply($method, $path, $status, $body, $headers)` | what the neighbour answers, with these headers added to the response |
| `$harness-><backend>->replyTo($method, $path, $query, $status, $body, $headers)` | the same, for a request whose query has these values; the reply naming the most of them wins |
| `$harness-><backend>->replyWith($method, $path, $answer, $headers)` | the answer worked out from each request: `$answer` takes the `Received` and gives `[$status, $body]`; a reply naming no query, checked as the others |
| `$harness-><backend>->timeOut($method, $path, $query?)` | the neighbour does not answer in time: the client meets the timeout it would meet, at once; no reply lifts it |
| `$harness-><backend>->heal()` | the neighbour answers again: every `timeOut` is lifted, the replies stay |
| `$harness-><backend>->requests($method, $path)` | what reached the neighbour, with query and body |

A path any of them names may have a segment in braces, `/orders/{id}`, which takes any one
segment. The exact path wins over a template; of two templates the first declared
wins. `requests` returns the requests whose path the template takes, and the
contract check and the records name a request by its real path.

| | |
|---|---|
| `$harness->http()` | a client of the service's own HTTP kernel: `get`, `post`, `put`, `patch`, `delete`, `send`; a response with `status`, `body`, `json()` |
| `$harness->run($job)` | a job by its class or an instance — see below |
| `$harness->work()` | what the service queued, run as its worker runs it, until nothing is left; returns each job and how it ended |
| `$harness->command($name, ...$args)` | a console command; returns its exit code, and `output()` what it wrote |
| `$harness->bus->deliver($routingKey, $body, $exchange?, $headers?)` | a delivery, routed by the bindings the service made to the consumers on the queues it reaches; returns how they settled it: `Settled::Acked`, `Requeued` or `Dropped` |
| `$harness->bus->published($routingKey?)` | what the service published, in order: exchange, routing key, headers and body |
| `$harness->get($id)` | a service of the container: the repositories, the entity manager, a model's connection — what a `Given` writes through and a `Then` reads back from |
| `$harness->boot()` | the service, booted now: for a `Given` that writes through Eloquent's static models |
| `$harness->replace($type, $instance)` | a granted service of the container, replaced before the service boots |
| `$harness->logs()` | what the service logged, under its real logger |
| `$harness->clock` | the service's clock: the wall clock until a step calls `set()`, then `advance()` |
| `$harness-><resource>->failWith($error?)` | the resource refuses the service — see Postgres, MySQL, SQLite and Redis |
| `$harness->database->refuse($table, ...$writes)` | the database refuses that table's writes: `refuseAfter($table, $rows, ...)`, and on Postgres `refuseCommit($table, ...)` — see Postgres |
| `$harness->database->heal()` | the database comes back, with the rows it held |
| `$harness->bus->failWith($error?)` | publishing throws what a closed connection throws, or the error given, until the next case |

The service boots at the first step that reaches it, so a `Given` declares and
replaces before anything is built. Each case boots a service of its own: a
singleton holding state does not carry it into the next case, and the static
state Laravel's own `TestCase` flushes is flushed too. The resources are
provisioned once per run and put back before every case: a database to what the
migrations left, Redis empty.

A call no step answered gets a 501 and fails the case, named. After the case,
every request and every answer is checked against the neighbour's contract: an
unknown route or method, an undocumented status, or a body of the wrong shape
fails it. So does a request the service sends past the stand-ins — a
`new GuzzleHttp\Client()` or `HttpClient::create()` of its own —, which the
harness's proxy refused.

PHP runs a request to its end: when a step returns, the service has done all the
request made it do, and nothing is in flight. So a neighbour cannot be held while
a step answers another; `timeOut` gives a case the slow neighbour instead.

**`Given` writes through the container's own repositories**, never through the
operation under test, and **`Then` reads back through them**, not out of the
answer: it catches "answered right, persisted wrong".

## `Harness.php`

```php
final class Harness extends \Specrig\Symfony\Harness
{
    public function __construct(
        public readonly Backend $billing = new Backend('https://billing.reminders.test', setting: 'BILLING_URL', contract: '../docs/billing.yaml', failure: 'Error'),
        public readonly Postgres $database = new Postgres('DATABASE_URL'),
        public readonly Redis $cache = new Redis('REDIS_URL'),
        public readonly Bus $bus = new Bus('RABBIT_URL'),
    ) {
        parent::__construct();
    }

    public function service(): string
    {
        return 'reminders';
    }

    protected function constants(): array
    {
        return ['REMINDERS_LIMIT' => '1'];
    }

    protected function allow(): array
    {
        return [FraudCheck::class];
    }

    protected function running(): array
    {
        return [ConsumePaymentsCommand::class];
    }
}
```

A Laravel service's extends `\Specrig\Laravel\Harness`; the rest is the same.

| member | |
|---|---|
| a `Backend` | an HTTP neighbour: its origin, the variable that points the service at it, its OpenAPI document, the schema of its 5xx |
| a `Postgres`, `Mysql`, `Sqlite` or `Redis` | a real system, and the variable that receives its address |
| a `Bus` | RabbitMQ, stood in for in process in place of the php-amqplib connection the container holds, and the variable that holds its address, answered with one that leads nowhere |
| `constants()` | the other variables the harness answers, as given |
| `allow()` | the services of the container a case may replace |
| `running()` | the console commands that consume, run at the boot as production runs them |
| `kernel()` | Symfony: the kernel's class, where it is not `App\Kernel` |

A grant is a class name, so a renamed interface breaks the harness instead of
lingering in a list.

## Background work

Nothing runs by itself in a case: a worker that wakes on its own would send, at a
moment no case chose, what no step answered — a failure with a true message and
no cause in the case. So a step runs it.

**A job.** `$harness->run(SendReminders::class)`. Laravel resolves it from the
container and calls `handle`, `__invoke`, `run` or `execute` with the container's
method injection; an instance of a `ShouldQueue` job runs serialised and fired,
as the worker runs it. Symfony takes a service of the container by `__invoke`, `run`, `execute`
or `handle`; a message class one of the service's schedules sends is dispatched
as its scheduler dispatches it; a message instance is dispatched as a worker hands
it on.

**What the service queued.** Laravel's queue connections — every one but `sync`,
`null`, `deferred`, `background` and `failover` — are replaced by one of the
harness's own that keeps the payloads, so a job dispatched with a delay waits for
the harness's clock. Symfony's async Messenger transports are replaced by
in-memory ones that serialise. `$harness->work()` runs what is there, as the
worker would, until nothing is left: what a job queues runs in the same call.
A job that throws is returned, not thrown; the step says whether that is a
failure.

**A consumer.** A php-amqplib consumer is a long-running command: it declares,
binds, `basic_consume`s and loops on `wait()`. The commands `running()` names run
at the boot over the bus stand-in's connection, which says the channel is not
consuming, so the loop ends at once with its exchanges, queues, bindings and
consumers kept. `$harness->bus->deliver` routes a delivery by those bindings, as
the exchange would — a topic pattern with `*` and `#`, a direct key, a fanout —
and calls the callback of every consumer on the queues it reaches. So a case
exercises the service's own dispatch, and a binding with a typo is a red case. A
key no binding takes throws, naming the bindings there are; a key two exchanges
take wants the exchange named. A delivery the consumer leaves unsettled fails the
case after it, named, unless it consumes with `no_ack`.

What the service publishes is recorded and not delivered back to it by itself: a
step delivers it, so the case says that the second half happens.

**A command** runs through the service's own console — `artisan`, `bin/console` —
in the case's application, and its exit code is the step's result.

## Settings

A PHP service reads its settings from the environment, and the harness sets the
environment before the boot: its answers, and every other variable
`tests/checks.yaml` says the code reads unset, so a developer's own
`BILLING_URL` does not send a case to the real billing and the service sees the
default its code ships with.

Laravel runs with `APP_ENV=production` and reads no `.env`: that file is ignored
by git, somebody's machine. Its config, route and event caches are pointed away
from `bootstrap/cache`. Symfony runs in `prod` without debug, with `.env` and
`.env.prod`, which are committed as its defaults, and never `.env.local`; its
container is compiled once per run into a directory of the run's own.

The boot is checked against `tests/checks.yaml`, which `specrig surface` writes from
the code: the variables it needs, those it reads with a fallback, and the console
commands that bind a queue. A needed variable answered by neither `.env` nor the
harness fails the boot, named; so does a variable the harness answers that the
code does not read, and a consumer `running()` leaves out. In Laravel every
`env()` has a fallback — null, if no other — so only Symfony has variables a boot
needs: `%env(X)%` with no `default:` processor, `#[Autowire(env: 'X')]`.

A resource takes its own address from its own chain — the address given, then
`<SERVICE>_TEST_POSTGRES` and the like, then a container — so a developer's
database is welcome where the service's settings are not.

## Postgres

```php
public readonly Postgres $database = new Postgres('DATABASE_URL'),
```

The variable receives one URL — Laravel's `DB_URL`, Symfony's `DATABASE_URL` —
with Doctrine's `serverVersion` in it. The address is `address:` if given, else
`<SERVICE>_TEST_POSTGRES`, else a container started through the Docker socket and
kept between runs — starting postgres costs seconds, a database a fraction of one.
It takes anyone in without a password, so a run on the host publishes it on
loopback alone, and a run in a container, `TESTCONTAINERS_HOST_OVERRIDE` set, on
every interface. A container is kept for each: its `specrig.published` label and its
name, `specrig-postgres-postgres-17-alpine-loopback` or `…-everywhere`, say which, and
one published the other way is never reused. A container an earlier specrig started,
without the label, is not reused either and stays until it is removed.
The database is the run's own: `shop_test_<pid>`, created at the first boot and
dropped when the run ends. A run killed before its end leaves its database behind,
and the next run drops it: a name of that shape, marked by specrig over an hour
ago, with nobody connected.

The schema is the service's own, built at the first boot of the run: Laravel's
`migrate --force`; Symfony's `doctrine:migrations:migrate`, or the schema from its
mapping where it has no migrations. Then the rows the migrations wrote — a Laravel
migration's `DB::table()->insert()`, a Doctrine migration's `INSERT` — are copied
into a `specrig_baseline` schema, and where each sequence stood is remembered.
Before every case the database goes back to what the migrations left: every table
is truncated but the migrations' own and those `keep:` names, and the copied rows
are written back — a row a migration wrote is there in every case, a case's own is
gone, and ids go on after the seeded ones. Writing the rows back turns foreign keys
and triggers off for one transaction, which needs a superuser: the container's role
is one, and migrations that write no rows need none. A row a migration writes needs
no `keep:`; a kept table is one no case resets.

`$harness->database->failWith()` points the service's connection at a port where
nothing listens: what connects is refused, as by a database that is down, and the
service meets the driver's own exception. An error given instead fails every
statement with it. A fault a step sets before the boot waits for it, so the
migration goes through; the next case boots whole.

`$harness->database->refuse('orders')` makes Postgres itself refuse every insert,
update and delete on that table, for every connection, the case's own included;
reads keep working, and the exception says `specrig: insert on orders is refused`.
Writes named — `refuse('orders', Write::Delete)`, `Specrig\Write` — are the only ones refused.
`refuseAfter('orders', 2)` lets the first two rows through, `refuseCommit('orders')`
lets the statements pass and fails the commit of a transaction that wrote the table.
The triggers live in a schema of their own, `specrig_refusal`, which discovery and
the baseline never list. `heal()` is the database coming back in the middle of a
case: it ends `failWith()` and drops every refusal, and keeps the rows. A refusal a
step sets before the boot waits for it too; the reset before every case drops what
is left.

## MySQL

```php
public readonly Mysql $database = new Mysql('DATABASE_URL'),
```

What Postgres does, on MySQL 8: one URL in the variable, `mysql://` with Doctrine's
`serverVersion` and `charset=utf8mb4`; `address:`, else `<SERVICE>_TEST_MYSQL`, else a
`mysql:8.4` container kept between runs, root without a password, published on
loopback; a database of the run's own, `shop_test_<pid>`, swept the same way. MySQL
keeps no comment on a database, so specrig's mark is the comment of a `specrig_mark`
table in it, and a database is dropped after the connections to it are killed: a
transaction left open would hold the drop for good. `Mysql` sets the URL alone: a
Laravel service's `DB_CONNECTION` is the harness's `constants()`, where `init` writes
`mysql`.

The reset puts back only what a case changed, because in MySQL truncating a table,
dropping a trigger and setting a counter are DDL, tens of milliseconds each. The rows
the migrations wrote are copied into `specrig_kept_<n>` tables beside the service's,
which discovery never lists. Before every case one `CHECKSUM TABLE` finds the tables
that differ, and only those are emptied with `DELETE` and written back, in one
transaction with foreign keys off on a connection of specrig's own, closed after,
and with `NO_AUTO_VALUE_ON_ZERO`, so a row the migrations put at id 0 keeps it.
A trigger that would fire on that — an
insert trigger of a table written back, a delete trigger of a table emptied — is
dropped first and made again after, in the `sql_mode` it was made in and in its
order; one of the migrations' triggers found missing, say after a reset that failed
halfway, is made again too. Where `AUTO_INCREMENT` moved, it is set back.

`failWith()` points the service's connection at a closed port, as on Postgres.
`refuse()` and `refuseAfter()` are a `BEFORE` trigger per write, which ends the
statement with `SIGNAL SQLSTATE '45000'` and `specrig: insert on orders is refused`;
the quota is a `specrig_refusal` table. There is no `refuseCommit()`: MySQL checks no
constraint at the commit, so there is nothing a commit could fail on.

## SQLite

```php
public readonly Sqlite $database = new Sqlite('DB_URL'),
```

The database is a file of the run's own, in a directory of its own in the system's
temporary directory, and the variable receives `sqlite:////…/shop.db`; it is removed
when the run ends, and a run killed before its end leaves the directory behind.
`Sqlite` sets the URL alone: a Laravel service's `DB_CONNECTION` is the harness's
`constants()`, where `init` writes `sqlite`. Foreign keys on the service's own
connections are the framework's call, as in production: Laravel turns them on,
Doctrine leaves them off. Before every case every table
but the migrations' own and those `keep:` names is emptied and the rows the
migrations wrote are written back, from a second file attached only to the
connection that resets, in one transaction with foreign keys off; every trigger is
dropped and made again around it, and the emptied tables' counters in
`sqlite_sequence` are set back. Virtual tables (FTS5, R*Tree) and their shadow
tables are left out, so the rows a case writes into them are not reset.

`failWith()` points the service's connection at that directory, which SQLite cannot
open: the service meets `unable to open database file`, as for a file that is gone.
`refuse()` and `refuseAfter()` are `BEFORE` triggers that `RAISE(ABORT, …)`, with the
quota in a `specrig_refusal` table. There is no `refuseCommit()`: only a deferred
foreign key fails a commit here, and the driver reports it as a broken foreign key, so
a case would test that branch instead.

## Redis

```php
public readonly Redis $cache = new Redis('REDIS_URL'),
```

The address is `address:`, else `<SERVICE>_TEST_REDIS`, else a container of the
run's own — starting redis costs less than a second, so nothing is kept — removed
when the run ends. Before every case `FLUSHDB` empties it. The service's address is
a gate's: a process of the run's own that forwards to the server. `failWith()`
closes it, at any moment of a case: every connection the service holds is cut and
every new one is refused, until the next case. A fault a step sets before the boot
waits for it, so the service boots with its Redis up.

## The records

Both are specrig's format and say so first — `specrig: surface/1`,
`specrig: flows/2` — so that `specrig-flows` finds the service by them and reads
them beside the others; the protocol's `records.md` is what every writer
agrees on, and its fixtures run here in `FormatTest`. Each is rewritten by what
has its source, and nothing compares it on the way: a project that rewrites them in
CI and then runs `git diff --exit-code` sees a record that fell behind as a diff.
[What else is worth running there](https://github.com/specrig/specrig-go#in-ci)
is the same for every stack.

**`tests/surface.yaml`** lists what the code can serve, consume, publish and
call; `vendor/bin/specrig surface` writes it, through
`nikic/php-parser`, from the autoloaded code and, for Laravel, `routes/`,
`config/` and `bootstrap/`:

| | recognised at |
|---|---|
| serves | Laravel: the routes files `withRouting` loads, with `apiPrefix`, `prefix` and `group`, `Route::get` and the other verbs, `match`, `any`, `resource` and `apiResource` with `only` and `except`. Symfony: `#[Route]` on controllers and their classes, invokable ones included, and the YAML routes and imports under `config/routes` |
| consumes | `queue_bind`, by the routing key it binds; a key bound with a wildcard is written as bound — `orders.*` |
| publishes | `basic_publish` and `batch_basic_publish`, by the routing key they name |
| calls | a request through Laravel's `Http` or a `PendingRequest`, Guzzle, or Symfony's `HttpClientInterface` |
| clients | the requests above, by the class that sends them |

A name is followed through constants, interpolation, concatenation, `sprintf` and
the callers of the method that builds it, and one that is not a constant at the
end of that chain is refused: it is a contract, and a contract has a name. A
route keeps its parameters as written, without requirements — `{order<\d+>}` is
`{order}`, `{id?}` is `{id}` — and a varying segment of a request is `{}`; a
request whose whole address comes from data is `GET external`.

What a record cannot learn from the code — the neighbour a client calls — goes
into `specrig.yaml` beside it, with the tool `init` names there for the plugin:

```yaml
guard: [php, vendor/bin/specrig]
flows:
  clients:
    App\Billing: billing
```

**`tests/flows.yaml`** lists what the cases make the service send. Whatever a
`When` step makes reach the service is an input — a request by the route it
matched, an event by its routing key, a job by its class, a command by its name —
and what left the service after it, until the next `When` or `Given`, is what it
sent: a request named by the route of the neighbour's contract that takes it, an
event by its routing key. A refusal is named by its status and what the service
says it is: `HTTP 404 order_not_found` from a problem's `type`; a job that threw
by its exception's class, a command by `exit <code>`.

Every whole run rewrites it, a failing one included; a run narrowed by a path,
`--name` or `--tags` writes nothing, which the harness tells by the scenarios
that ran against the scenarios in `tests/features/`, read in the language of each
file's `# language:` directive, English by default.

## The protocol

The `specrig.md` that `init` writes holds the people and agents who write the cases
to three steps, with a stop after each: the cases, then approval by a human, then
the code, changed until every case that was red for its own reason is green; each
step's own text is in `specrig/`, read when its mode is switched on. Every edit
is made in a mode only the human switches — spec, redgreen or platform, and
redgreen until one is switched — and an edit the mode does not allow is a stop.
Auto mode, which the
human switches on too and nothing offers, runs the whole cycle without a stop for a
human who reviews it all at once.

| mode | may be edited |
|---|---|
| spec | `tests/features/**/*.feature`, and the models of the features in `tests/cells/` |
| redgreen | the steps and production code — anything but the cases and the platform's files |
| platform | the platform's files, and production code for a seam |
| auto | `tests/features/**/*.feature`, the models of the features in `tests/cells/`, the steps and production code — anything but the platform's files |

The platform's files are `tests/internal/`, `tests/behat.php`, `specrig.yaml`,
`AGENTS.md` and `CLAUDE.md`; `specrig.md`, `specrig/`, `tests/rules.md`,
`tests/surface.yaml`, `tests/checks.yaml` and `tests/flows.yaml` are generated and open in no mode. The cases are in
`tests/features/`, not `tests/feature/`: on a case-insensitive filesystem that is
Laravel's `tests/Feature/`, and its PHPUnit tests would be cases. An **area** is a
named set of paths, opened in its own modes or granted by the human on top of
one:

| area | paths | open in | granted in |
|---|---|---|---|
| `composer` | `composer.json`, `composer.lock` | platform | redgreen — a package a step needs is not a platform change |
| `steps` | `tests/steps/` | as the table says | platform — steps that follow a harness change |

`specrig.yaml` declares the service's own under `agents.areas`, and replaces a
default by naming it; a monorepo's shared contract is one:

```yaml
agents:
  areas:
    contract:
      paths: [../../shared/api/]
      modes: [spec, platform]
```

`rules` prints what the tables of `specrig.md` are rendered from — the modes, the
layout and every area's paths — for the service in the working directory, as one
line of JSON, rules/1 of the protocol:

```
vendor/bin/specrig rules
```

The tool is the service's own dev dependency, so the rules move with the service's
version of specrig. In Claude Code the specrig plugin enforces them:

```
/plugin marketplace add specrig/specrig
/plugin install specrig@specrig
```

`/specrig:spec ./path/to/service` switches, `/specrig:allow composer` grants, and
the plugin reads the rules of the tool `specrig.yaml` names once a session and
refuses an edit the mode does not allow before it happens. It runs on the
machine Claude Code runs on, so it needs PHP there and the service's `vendor/`
installed by it; without them the edits are let through, and the plugin says so
once.

### The model of a feature

Before the cases, spec mode writes the model of the feature to `tests/cells/`,
one file a feature, committed with the cases: the rules it keeps, what it touches, and
an answer to each of its cells — a case, another cell, a fact, out of scope, or a
question for the owner. `specrig-cells`, released with
[specrig-go](https://github.com/specrig/specrig-go/releases) for macOS, Linux and
Windows with `checksums.txt`, adds the cells of what the feature touches from
`tests/surface.yaml` and fails while a cell has no answer, a case it names does not
exist, an `as` names nothing, an `out` does not say whose it is, no rule is written or
a question is open; with no file named it checks every model of the
service, as the protocol's
[cells.md](https://github.com/specrig/protocol/blob/main/cells.md) says:

```bash
curl -fsSLO https://github.com/specrig/specrig-go/releases/latest/download/specrig-cells-linux-amd64
```

```bash
curl -fsSLO https://github.com/specrig/specrig-go/releases/latest/download/checksums.txt
```

```bash
shasum -a 256 --check --ignore-missing checksums.txt
```

Made executable and put on the `PATH` as `specrig-cells`, it runs from the
service's directory:

```bash
specrig-cells .
```

Where the neighbours are in the same repository, `specrig-cells --system <root> .`
also asks about each refusal their cases and the service's disagree on.

```bash
SPECRIG_COVERAGE=<file> php -d pcov.directory=. vendor/bin/behat -c tests/behat.php
```

records what the cases run of the service's code, on a PHP with the pcov extension and
with `phpunit/php-code-coverage`, which comes with PHPUnit; `specrig-cells --coverage
<file> .` then asks about each place no case ran in the code a model names, and lists the
rest. Left to itself pcov reads only `src`, `lib` or `app`, so the run is refused without
`pcov.directory`.

```bash
specrig-cells --breaks --since main --first "vendor/bin/behat -c tests/behat.php --stop-on-failure tests/features/refunds.feature" \
  . -- vendor/bin/behat -c tests/behat.php --stop-on-failure
```

asks what the cases check: it makes each condition the branch changed always true and always
false and names those no case noticed. Each break runs on the feature's own cases, the command
of `--first`, and on the whole suite only where they stay green; one a case noticed is not run
again while the function around it and the tests' lines stand. Without `--since` it
breaks the code the models name, and with `--coverage <file>` it leaves out what no case ran,
which has its question already. The files stay as they are and the service is not copied:
the harness gives PHP the broken text as it includes the file.
`specrig-cells --swap <file>=<other> . -- vendor/bin/behat -c tests/behat.php` runs the suite once on a break of your
own.

```bash
specrig-cells --rules tests/rules.md .
```

writes one page from the models and the cases: the rules of every feature, what the
owner decided, the open questions, and the answers to one kind of cell side by side.
It is what a reviewer reads first, as a diff, and no mode opens it.

## Limits

- Laravel 12 and 13 with `bootstrap/app.php`; Symfony 7.4 and 8 with a kernel
  that is not `final`, since the harness subclasses it.
- A neighbour is stood in for where the framework builds the client. A client the
  service builds itself reads the proxy from the environment — curl, Guzzle and
  Symfony's clients do — and is refused, the case failing on it; PHP's own
  `http://` stream wrapper reads no proxy, so a `file_get_contents` of a URL is not
  caught at all. An `https://` request meets the refusal as a 502 answer or as a
  transport error, as the libcurl under it decides.
- No gRPC either way: a PHP service serves gRPC only under RoadRunner.
- The database is one URL in one variable: Laravel's `DB_URL`, Symfony's
  `DATABASE_URL`. A connection configured host by host is not pointed anywhere.
- php-amqplib is the bus with a stand-in, and its connection has to come from the
  container. A consumer through another client is a command the harness cannot
  drive; Symfony Messenger's AMQP transport is replaced by an in-memory one like
  any async transport, and its messages are named by class, not routing key. A
  headers exchange throws, naming itself.
- `Mysql` is MySQL 8: its reset reads `information_schema_stats_expiry`, which
  MariaDB does not have. MariaDB is not tried, and `init` gives a service on it no
  database.
- Behat runs from the service's directory: `vendor/bin/behat -c tests/behat.php`.
- `tests/surface.yaml` reads what the table above names: a request through a
  library it does not, an SDK say, is not in it.

## Development

```bash
make generate
```

```bash
make test
```

The first rewrites the two samples' `tests/surface.yaml`, `tests/checks.yaml`,
`specrig.md` and `specrig/` through the tool. The second installs every package with the local Composer and
runs the tests with the local PHP, 8.4 or later: the core's own in `tests/` — the
records, the contract check, the stand-ins, the proxy, the Postgres, MySQL, SQLite and Redis resources, the protocol's record and
agents fixtures, `rules`, `surface` and `init` over the apps in `tests/fixtures/laravel` and
`tests/fixtures/symfony` —, each harness's own against its sample, on MySQL and SQLite
as well as Postgres — the Symfony one's schema from the sample's mapping there, since
its migration is Postgres's SQL —, then the suites of the two samples in `samples/`,
which rewrite their `tests/flows.yaml`. The resources start in Docker. `make
test-docker` and `make generate-docker` do the same in the image the shop sample
builds, given the host's Docker socket.

```bash
docker rm -f $(docker ps -aq --filter label=specrig=postgres)
```

removes the kept Postgres containers, and `label=specrig=mysql` the MySQL ones.
`make test-docker` keeps containers of its own, published on every interface, beside
those a run on the host keeps on loopback.

```bash
make protocol
```

refreshes the copies of the protocol from a checkout of it beside this one,
`PROTOCOL` to name another; the tests then run against the new copy.

## Releasing

The packages are developed here and published from a read-only mirror each, since
Packagist takes a package from the root of a repository:

| package | from | mirror |
|---|---|---|
| `specrig/specrig` | `packages/specrig` | `specrig/specrig-php-core` |
| `specrig/laravel` | `packages/laravel` | `specrig/specrig-php-laravel` |
| `specrig/symfony` | `packages/symfony` | `specrig/specrig-php-symfony` |

On every push to `main` and every tag `v*`, `.github/workflows/release.yml` runs
`make generate` and `make test`, fails when they leave a diff, and then pushes each
package's history, split out with `git subtree split`, to its mirror: `main` to its
`main`, a tag to the same tag. A version is one tag here:

```bash
git tag v0.1.0
```

```bash
git push origin v0.1.0
```

All three mirrors get it, and they move together: an adapter requires the core of
its own version, `self.version`. An adapter's archive leaves out its `tests/` and
`phpunit.xml`, which run only against the samples here. Issues and changes come
here; a mirror takes only the workflow's pushes, and a commit made in one stops
the next push to it.

Once, before the first push that is to reach the mirrors:

1. the three mirrors, created empty on GitHub;
2. a fine-grained token with read and write access to the contents of the three,
   saved in this repository as the secret `SPLIT_TOKEN`;
3. after the first run, each mirror submitted to Packagist, with its update hook,
   so a push to the mirror reaches Packagist.
