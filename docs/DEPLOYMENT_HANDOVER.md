# CBT System — Deployment & Hosting Handover

**Project:** CBT SMP SCA  
**Deployment date:** 10 Desember 2026  
**Deployment status:** Installed — Pending Public Activation  
**Deployment commit:** c2dbdaa

## 1. Hosting Information

| Component | Configuration |
|---|---|
| Domain | cbt.pendaftaran-smpsca.web.id |
| Hosting panel | aaPanel |
| Operating system | Ubuntu 24.04.4 LTS |
| Web server | Apache 2.4.62 |
| PHP | 8.2.31 |
| Laravel | 12.74.0 |
| Database engine | MySQL 8.0.45 |
| Database | db_cbt_system |
| Application environment | Production |
| Debug mode | Disabled |
| School | SMP SCA |
| School code | sca |
| Repository | nabilnk/cbt_system |
| Branch | main |

## 2. Application Access

- Staff portal: https://cbt.pendaftaran-smpsca.web.id/login
- Student portal: https://cbt.pendaftaran-smpsca.web.id/siswa/login
- Public access: Temporarily blocked
- Administrator account: Configured

Credentials are stored separately and must not be committed to the repository.

## 3. SSL Configuration

- Certificate provider: Let's Encrypt
- Certificate expiration: 10 March 2027
- Public TLS verification: PASS
- Origin TLS verification: PASS
- Cloudflare Full (strict): Pending confirmation
- HTTP to HTTPS redirect: Pending
- Automatic certificate renewal: Not verified

## 4. Automatic Scheduler

Laravel Scheduler is configured to execute every minute.

Scheduled commands:

- cbt:finalize-exams
- cbt:evaluate-exams
- cbt:score-regular

Manual scheduler execution completed successfully.

Automatic cron installation completed successfully.

## 5. Automatic Backup

- Frequency: Daily
- Schedule: 02.00 WIB
- Configured retention: 14 days
- Database backup: Enabled
- Application configuration backup: Enabled
- Application storage backup: Enabled
- First backup: Successful
- Backup checksum verification: Successful
- Restore simulation: Pending
- Off-site backup: Pending

## 6. Deployment Verification

| Verification | Status |
|---|---|
| Server readiness | PASS |
| Laravel installation | PASS |
| Database migration | PASS |
| Administrator setup | User confirmed |
| Apache configuration | PASS |
| Staff login rendering | User confirmed |
| Student login rendering | User confirmed |
| Frontend assets | User confirmed |
| Public TLS | PASS |
| Origin TLS | PASS |
| Scheduler installation | PASS |
| First backup | PASS |
| Final security hardening | User confirmed |
| Public activation | Deferred |
| Online authentication testing | Pending |
| Production acceptance | Pending |

## 7. Remaining Activation Tasks

- Confirm Cloudflare Full (strict).
- Enable HTTP to HTTPS redirection.
- Activate protected staging access.
- Verify administrator authentication.
- Verify online application functionality.
- Complete staging acceptance.
- Complete backup restore, security and capacity validation before production release.

## 8. Release Decision

Hosting installation: COMPLETE.

Public activation: DEFERRED.

Staging acceptance: PENDING.

Production release: HOLD.

Real examination operation: HOLD.

The application is installed on the hosting server. Public access remains restricted until the remaining security and acceptance requirements are completed.