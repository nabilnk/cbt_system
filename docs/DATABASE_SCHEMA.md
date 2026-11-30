# CBT System - Database Schema

## Identity Foundation

### schools

- id: Primary key
- name: School name
- code: Unique school code
- timezone: School timezone
- is_active: Operational status
- created_at
- updated_at

### users

- id: Primary key
- school_id: Foreign key to schools
- name: User name
- email: Nullable, globally unique
- nisn: Nullable, 10-character string
- role: admin, teacher, student
- password: Hashed password
- is_active: Account status
- email_verified_at
- remember_token
- created_at
- updated_at

## Relationships

- School has many Users.
- User belongs to one School.

## Constraints

- Every user must belong to a valid school.
- NISN is unique within a school.
- School deletion is restricted
  while related users exist.
- Only supported application roles are permitted.

## Indexes

- Unique school code
- Unique user email
- Unique school_id and nisn
- Composite school_id, role and is_active

## Future Modules

- School settings
- Licensing
- Student profiles
- Teacher profiles
- Academic master data
- Teacher assignments
- Exam and question management
- Exam execution
- Scoring and reporting