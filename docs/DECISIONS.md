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

## ADR-008 - Identity Architecture

Status: Accepted

Use a centralized users table for all application roles.

Each account belongs to one school in V1.

Staff accounts use email.
Student accounts use NISN.

Student email is optional.
NISN must be unique within its school.
Staff email remains globally unique in V1.

Academic profiles and teacher assignments
will be implemented separately.

## ADR-009 - Authorization Foundation

Status: Accepted

Use PHP backed enums for application roles.

Use middleware for role and account status checks.

Use policies for resource-level authorization.

Use school-scoped queries for tenant-owned records.

Tenant isolation must be tested for every
new business module.

## ADR-010 - Initial Account Provisioning

Status: Accepted

Create the initial school and administrator
using the cbt:setup-school Artisan command.

Never store production credentials
in seeders or committed source code.

Use a database transaction for provisioning.

## ADR-015 - Application Layout Architecture

Status: Accepted

Use a shared application base layout.

Use a separate staff layout for administrators
and teachers.

Use a student layout without administrative navigation.

Examination fullscreen pages will use a dedicated
exam layout.

## ADR-016 - Role-Based Navigation

Status: Accepted

Centralize staff navigation in config/navigation.php.

Filter visible menu items by user role.

Disable menu items when their routes are unavailable.

Backend middleware and policies remain authoritative
for access control.

## ADR-017 - Design System

Status: Accepted

Use reusable anonymous Blade components.

Maintain application layout styles separately
from authentication styles.

Use local SVG icons without external CDN dependencies.

Use Alpine.js for theme, sidebar and dropdown states.

Persist only non-sensitive UI preferences
in localStorage.