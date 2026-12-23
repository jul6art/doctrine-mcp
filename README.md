<p align="center">
    <a href="https://devinthehood.com/"><img src="https://github.com/jul6art/symfony-skeleton-generator/blob/master/public/img/logo.png?raw=true" alt="logo dev in the hood" width="400"></a>
</p>

Doctrine MCP server
===================

<p align="left">
    <a href="https://opensource.org/licenses/MIT" target="_blank"><img src="https://img.shields.io/badge/License-MIT-yellow.svg" alt="License"></a>
    <img src="https://img.shields.io/static/v1?label=stable&message=v1.4.0&color=0ea5e9" alt="Version">
</p>

**Read-only.** It never writes, and it returns the structure of your model, **never a row of your tables**.

A database MCP server sees tables. A coding agent that writes Symfony code needs the **mapping**: which property hides behind
`num_fac`, what a relation cascades to, which filter is active, which listener writes behind its back.

`doctrine-mcp` reads all of it from the ORM and answers in short, structured replies.

Requirements
------------

- PHP ^8.4
- Symfony ^7.4 || ^8.0
- Doctrine ORM ^3.4.1, DBAL ^4.5, DoctrineBundle ^3.0

Installation
------------

```shell
composer require --dev jul6art/doctrine-mcp
```

Then register it in `config/bundles.php` (Flex does this for you):

```php
Jul6Art\DoctrineMcp\DoctrineMcpBundle::class => ['dev' => true, 'test' => true],
```

⚠️ **Never `all`.** This is a development dependency: a production `composer install --no-dev` does not have the class.

### Claude Code and other MCP clients

```shell
vendor/bin/doctrine-mcp install                                                        # adds the server to .mcp.json
vendor/bin/doctrine-mcp install --console="docker compose exec -T php bin/console"     # when PHP lives in Docker
```

### Symfony AI Mate

Nothing to declare: `vendor/bin/mate discover` finds the package, and its tools appear in `vendor/bin/mate tools:list`.

### The command line

```shell
bin/console doctrine-mcp:call describe_entity --input='{"entity": "Invoice"}'
```

Tools
-----

| Tool | What it returns |
| --- | --- |
| `list_entities` | Entities, tables, number of fields and relations |
| `describe_entity` | Fields, physical columns, types, relations, indexes, declared callbacks and listeners, triggers and foreign key actions of the database |
| `find_column` | The way back: from a physical column to its property |
| `relation_graph` | A Mermaid diagram of the entities around one |
| `dql_to_sql` | The SQL a DQL query becomes, active filters included, and the filters it leaves out; no SQL when an active filter lacks its value; nothing is executed |
| `pending_migrations` | Migrations not applied yet (needs `doctrine/doctrine-migrations-bundle`) |
| `schema_drift` | The differences between the mapping and the database |
| `explain` | The plan of a query, without running it. **Off by default**, see below |

⚠️ `describe_entity` lists the writes that are **declared**: callbacks and listeners in the code, triggers and `ON DELETE` /
`ON UPDATE` actions in the connected database. A bulk DQL or SQL update or a stored procedure is not visible there, so an empty
list never means that nothing writes a field. When the database does not answer, or hides its triggers from the account, the
reply says that they are unknown, and still describes the mapping. Triggers are read on PostgreSQL, MySQL, MariaDB and SQLite.

⚠️ The plan of `explain` comes without its literals. MySQL and MariaDB read a table of one row while they plan, and would
write its values there.

Always up to date
-----------------

The server never boots your application. Each call runs a short console command, so an entity changed a second ago is
described as it is now, even with a metadata cache that outlives the request, and a syntax error in your code gives an error message instead of a dead server.

Configuration
-------------

```yaml
# config/packages/dev/doctrine_mcp.yaml
doctrine_mcp:
    integrations:
        # auto (default): used when present. true: required, the container fails to compile without it. false: never.
        devtools: auto
    # The SQL filters that your application only enables during a request. Only the tools of doctrine-mcp see this.
    filters:
        tenant:                    # the name of the filter in the configuration of Doctrine
            tenant_id: 42          # its parameters: a value, or a list of values
        soft_delete: ~             # a filter that takes no value
    explain:
        # Sends one read-only SELECT to EXPLAIN, never ANALYZE, on a connection of its own.
        enabled: false
        connection: ~
```

Without `filters`, a multi-tenant query has no SQL when its filter is enabled without a value, or a warning when the filter is
not enabled. With it, the SQL is the one your application sends for that tenant, and the reply names the filters enabled this
way. The value is written by you, never by the agent. `'%env(default::DOCTRINE_MCP_TENANT)%'` reads it from the environment of
the console; while the variable is not set, or blank, the filter stays as your application has it.

The value is part of the SQL that the agent reads: write an id there, never a secret. The warnings and refusals of doctrine-mcp
about a filter name its parameter, not its value.

⚠️ Give `explain.connection` a database account **without write privileges**. The package refuses anything but a single
`SELECT` and rolls its transaction back, but the account is the barrier that does not depend on our code.

Integrations
------------

**None of these packages is needed.** Each one adds something when it is installed *and* registered in the current
environment; a compiler pass decides, and removes the rest from the container.

| Package | What it adds |
| --- | --- |
| `doctrine/doctrine-migrations-bundle` | Adds the pending_migrations tool |
| `symfony/ai-mate` | Offers the same tools to any coding agent through vendor/bin/mate |
| `api-platform/symfony` | Adds the exposed operations and filters to an entity |
| `jul6art/core-bundle` | Marks the encrypted fields, the soft-deleted entities and the purge rules |
| `jul6art/audit-bundle` | Marks the audited entities, and warns that bulk updates leave no audit trail |
| `jul6art/push-bundle` | Marks the entities broadcast in real time |
| `jul6art/devtools` | Adds the workflows that reach an entity |

`bin/console doctrine-mcp:about` shows the state of each integration and what to do about it:

| State | Meaning |
| --- | --- |
| `active` | in use |
| `not_installed` | the package is missing |
| `not_registered` | installed, but its bundle is not enabled in this environment |
| `not_configured` | enabled, but the service it needs is missing |
| `disabled` | turned off in the configuration |

### Add your own marks

Implement `EntityEnricherInterface` in your application to add what your project knows about an entity. Nothing to
declare: the service is found by autoconfiguration.

Quality assurance
-----------------

```shell
composer qa            # cs-check + rector-check + phpstan (level max) + phpunit
```

The CI also runs the `lowest` dependency set, and a `standalone` job that installs this package in a new Symfony project
and checks that it pulled no other `jul6art/*` package.

Contributing
------------

Bug reports and pull requests are welcome: read [CONTRIBUTING.md](.github/CONTRIBUTING.md) first. For a security problem,
follow [SECURITY.md](.github/SECURITY.md) instead of opening an issue.

This is an independent project. It is not affiliated with Symfony SAS, Anthropic or the Doctrine project.

License
-------

doctrine-mcp is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

&copy; 2026 [Jul6Art](https://devinthehood.com/)
