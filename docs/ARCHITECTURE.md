# CBT System - Application Architecture

## Architecture Style

Modular Monolith with Multi-Tenant Foundation.

## Technology Stack

- Laravel 12
- PHP
- MySQL
- Blade
- Tailwind CSS
- Alpine.js
- Vite
- PHPUnit

## Application Layers

### Presentation

- Blade layouts
- Blade components
- Staff portal
- Student portal
- Authentication portal
- JavaScript components
- CSS design system

### HTTP Layer

- Routes
- Controllers
- Form Requests
- Middleware
- Policies

### Business Logic

- Domain-oriented services
- Authentication services
- Future exam engine services
- Future scoring engine services

### Persistence

- Eloquent models
- MySQL database
- Database migrations
- Model factories

## Request Security

1. Authentication
2. School context validation
3. Active account validation
4. Role authorization
5. Resource authorization
6. School-scoped database queries

## Identity

All users belong to a school.

Supported roles:

- Admin
- Teacher / Supervisor
- Student

Staff login uses email.
Student login uses NISN.

## Frontend Architecture

- layouts/auth.blade.php
- layouts/app.blade.php
- layouts/staff.blade.php
- layouts/student.blade.php
- Reusable Blade UI components
- Centralized role-based navigation
- Alpine.js application state

## Testing Strategy

SQLite in-memory for routine testing.

MySQL testing for database compatibility.

Dedicated testing database and restricted
database credentials are mandatory.

## Future Modules

- School settings
- Licensing
- Academic master data
- Question management
- Examination management
- Exam engine
- Monitoring
- Scoring engine
- Reporting

## Architecture Constraints

The application must preserve school isolation,
data integrity, and authorization across all modules.

Business logic must remain separated from
presentation and HTTP controller responsibilities.