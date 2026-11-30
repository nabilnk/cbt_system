# CBT System

## Product Version

V1.0 - Single School, Multi-School Ready

## Architecture

Modular Monolith with Multi-Tenant Foundation.

## Roles

- Admin
- Teacher / Supervisor
- Student

## Core Modules

- Authentication and Authorization
- School Management
- Licensing
- Academic Master Data
- Question Bank
- Question Versioning
- Exam Period
- Exam Management
- Practice Questions
- Multi-Exam Session
- Enrollment
- Token Management
- Exam Engine
- Anti-Cheat
- Monitoring
- Scoring Engine
- Reporting
- Audit Log

## Question Types

1. Multiple Choice
2. Multiple Response
3. Category
4. Matching
5. Short Answer
6. Essay

## Scoring Methods

- Regular Scoring
- Response-Based Scoring

VN/IRT formula and score scaling require validation
before production implementation.

## Target Devices

- Desktop
- Laptop

## Import Formats

- Excel
- Word DOCX with images

PDF import is deferred.

## Core Business Rules

- Fullscreen is mandatory during examinations.
- Every examination starts with practice questions.
- Multiple exams may belong to one session.
- Exams must be completed sequentially.
- Submitted exams cannot be reopened by students.
- Response-based scoring uses eligible participants
  across sessions in the same exam period and version.
- Answer evaluation supports partial credit.

## Requirement References

- Client requirements
- Rangkuman fitur CBT.docx
- Product Blueprint CBT V1.0
- Master Prompt CBT Laravel Development