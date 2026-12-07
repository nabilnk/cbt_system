# F.7.3 QA — all PENDING
| ID | Acceptance |
|---|---|
| F73-01 | Admin list empty/no period and valid period |
| F73-02 | 2,001+ distinct participants across valid sessions; list pages 1–41 accessible |
| F73-03 | 50 per page, last page remainder, no duplicate/missing IDs with stable roster |
| F73-04 | Class filter uses roster snapshot; same student in multiple sessions appears once |
| F73-05 | Filtered card includes all scheduled sessions, including other snapshot classes |
| F73-06 | Bulk page IDs equal listing IDs with unchanged roster |
| F73-07 | Individual print and foreign class/student denial |
| F73-08 | Student own card, no foreign period or injected student/class/batch |
| F73-09 | Foreign school admin, teacher, guest, inactive account/school denied |
| F73-10 | Legacy route redirect; foreign/cancelled session denied; legacy individual roster checked |
| F73-11 | Cancelled sessions excluded; missing schedule fails safely |
| F73-12 | Private no-store on list/print/redirect; middleware error paths reviewed |
| F73-13 | Print A4, long schedule, logo, timezone, no secrets, dark portal |
| F73-14 | Batch throttle and row safety limit; no unbounded print |
| F73-15 | Concurrent roster changes: document page drift, reprint after stable roster |
| F73-16 | F.7.1/F.7.2 authorization and student result regression |