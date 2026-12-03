# CBT System - Question Bank Architecture

## Overview

The question bank is built around stable question
identities and version-specific content.

## Core Entities

- Question
- QuestionVersion
- QuestionOption
- QuestionStimulus

## Question Types

1. Single choice
2. Multiple choice
3. Categorical choice
4. Matching
5. Short answer
6. Essay

## Authorization

- School-scoped access.
- Administrator access to school-owned questions.
- Teacher ownership and effective subject assignment.
- No question bank access for students.
- Recheck actor eligibility within mutation transactions.

## Version Lifecycle

Draft:
Question metadata and content may be prepared.

Published:
Question content becomes immutable.

Future revision:
Create a new draft version while preserving
previous published versions.

Future examination:
Reference explicit published question versions.

## Response and Scoring

Separate question response structure,
answer keys, rubrics and credit configuration.

Future statistical scoring must not overwrite
raw answer credit or historical question versions.

## Batch 3.1 Implementation

- Database schema and composite foreign keys
- Eloquent models and relationships
- Question type and status enums
- Question draft creation
- Draft metadata editing
- Published metadata protection
- Admin and teacher question bank pages
- Search, filtering and pagination
- Master data deletion protection

## Pending Implementation

- Question content editor
- Per-type response validation
- Answer key validation
- Partial credit configuration
- Essay rubrics
- Publication and revision workflow
- Question media and rich text sanitization
- Stimulus authoring and snapshot enforcement
- Excel and Word import
- Question sharing and archival policy
- Student-facing question projection
- Exam package integration