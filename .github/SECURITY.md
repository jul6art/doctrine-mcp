# Security Policy

## Supported versions

Only the latest release gets security fixes. Upgrade to it before reporting, in case the problem is already gone.

## What is in scope

`jul6art/doctrine-mcp` is a development tool, never meant for production. These matter most:

* **A write to the database** through `explain`, whatever the query or the privileges of the account.
* **A row of data** returned by any tool: this package returns structure and plans only.
* **Injection**: an argument reaching a shell instead of a separate argument of the process.
* **Untrusted text taken as an instruction**: a log line, a query or a URL returned outside `untrusted_data`, where an agent could obey it.

Out of scope: vulnerabilities in Symfony, Doctrine, Claude Code or any other third-party package. Report those to the
project that owns the code.

## Reporting a vulnerability

**Do not open a public issue for a security problem.**

Use [GitHub's private vulnerability reporting](https://github.com/jul6art/doctrine-mcp/security/advisories/new) (the **Security**
tab, then *Report a vulnerability*). Only you and the maintainers can read it.

<!-- Private reporting has to be switched on once per repository:
     gh api -X PUT repos/jul6art/doctrine-mcp/private-vulnerability-reporting -->

Please include the version, the shortest reproduction you have, and what an attacker gains.

## What to expect

* An acknowledgement within **7 days**, an assessment within **14 days**.
* For an accepted report: a fix, a [security advisory](https://github.com/jul6art/doctrine-mcp/security/advisories), and credit
  unless you ask otherwise.

This project runs no bug-bounty programme and offers no payment.
