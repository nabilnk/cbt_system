# CBT System - Master Data Architecture

## Overview

Phase 2 establishes school configuration,
licensing, academic structure, teacher accounts,
student accounts, and academic relationships.

## Data Ownership

Every school-owned resource must be scoped
to the authenticated user's school.

Composite foreign keys protect school ownership
and academic year consistency.

## School and Licensing

- Dynamic school identity and branding.
- Operator-controlled license configuration.
- Student quota includes inactive accounts.
- New student creation requires an active license.
- Existing account management remains available.

## Academic Calendar

- Academic years contain semesters.
- At most one academic year is active per school.
- At most one semester is active per school.
- An active semester belongs to the active year.
- Historical academic records are preserved.

## Subjects and Classes

Subjects are reusable across academic years.

Classes belong to individual academic years.

Referenced master data cannot be deleted while
historical relationships still exist.

## Teacher Management

Teacher accounts use the existing users table.

Teaching assignments reference a teacher,
subject, class, academic year and semester.

Teacher access is granted through effective
assignment combinations rather than role alone.

Exam supervision authorization will be managed
separately by the examination module.

## Student Management

Student accounts use NISN authentication.

NISN values remain strings.

Student class placements are stored separately
through enrollment history.

Class transfers preserve previous placements.

## Excel Import

- XLSX template download.
- Maximum 50 students per synchronous import.
- Maximum file size 2 MB.
- Row-level validation.
- Encrypted preview cache.
- Fifteen-minute preview expiration.
- School, administrator and session ownership.
- Transactional import commit.
- Import replay prevention.
- One-time initial credential download.

## Security

- Role-based middleware.
- School context middleware.
- Active account verification.
- Policy authorization.
- Scoped database queries.
- Password hashing.
- Database session revocation.
- Private response caching directives.
- Transactional master data mutations.

## Future Integration

Question Bank will reference subjects,
teachers and academic classifications.

Examinations will reference academic periods,
published question versions and eligible classes.

Exam sessions will use student enrollment
and separately authorized supervisors.

Historical examination records must not depend
solely on the currently active master data.

## Known Limitations

- Large-scale exam load testing is pending.
- Comprehensive malicious workbook testing is pending.
- Bulk student promotion is pending.
- Mandatory first-login password changes are pending.
- Full administrative audit logging is pending.
- Concurrent session revocation requires further testing.