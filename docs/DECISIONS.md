# Architecture Decision Records

## ADR-001 - Application Architecture

Status: Accepted

Use Laravel Modular Monolith architecture.
Prepare the database and authorization layer
for future multi-school support.

## ADR-002 - Technology Stack

Status: Accepted

- Laravel 12
- MySQL
- Blade
- Tailwind CSS
- Alpine.js
- JavaScript
- Vite
- PHPUnit

## ADR-003 - User Roles

Status: Accepted

- Admin
- Teacher / Supervisor
- Student

Teacher permissions depend on assignments.

## ADR-004 - Time Management

Status: Accepted

Store application timestamps consistently in UTC.
Display local time using the school timezone.

The server is authoritative for examination deadlines.

## ADR-005 - Scoring Architecture

Status: Accepted

Separate answer evaluation from scoring strategies.

Regular scoring and response-based scoring
must be independently maintained.

The exact VN/IRT algorithm remains pending validation.

## ADR-006 - Versioning

Status: Accepted

Published examination content and question versions
must remain consistent throughout execution and scoring.

## ADR-007 - Infrastructure

Status: Accepted

Start with database-backed sessions, cache and queue.

Introduce Redis and WebSocket infrastructure
when justified by functional or performance requirements.