Scope and Limitations of the Project

Eventia is a web- and mobile-based system developed to support the documentation and management of student-affairs events at the University of Southern Mindanao. Its scope covers digital event proposal and permit processing, role- and scope-based access, venue-confirmation requirements, QR-based attendance, offline-capable scanning, optional participant evaluation, deterministic analytics, report generation, project documentation, requirements-based functional testing, and deployment planning and readiness.

Covered events may be organized by recognized student organizations, student governing bodies, academic units, or authorized university offices under the applicable institutional workflow. Eventia records and supports these procedures but does not replace the authority, policies, or responsibilities of the Office of Student Affairs (OSA) and other responsible university offices.

In-Scope

1. Administrative, Institutional Approver, and Organizer Dashboards

Eventia provides web dashboards for OSA personnel, institutional approvers, authorized administrators, and organization officers. According to their assigned roles, organizational scope, and workflow tasks, users may prepare or review proposals, record decisions, monitor permit and attendance activity, manage eligible scanners and evaluation forms, examine authorized analytics, generate reports, and review relevant histories and audit records. Access is limited to the organizations, offices, events, participation scopes, and tasks for which the user has authority.

2. Event Proposal, Venue Confirmation, Permit, and Participation-Scope Management

Organizers prepare a Canonical Program/Project/Activity (PPA) Packet containing the event, schedule, venue, participant, budget, evaluation, and supporting information required by the applicable proposal process. On first submission, the proposal is bound to a published workflow template and routed to assigned institutional approvers. The workflow supports approval, rejection, revision requests, permitted Not Required decisions, controlled reassignment, notifications, and an auditable history of actions.

After all required permit-gating tasks and final approval are completed, Eventia issues a versioned Digital Permit that preserves the approved packet, evidence, and approval information. Eligible pre-event venue amendments return the proposal to the required review process, supersede the previous permit, and restrict scanning until a new permit version is approved. Earlier permit versions and approval records remain available for traceability.

For multi-organization events, invited organizations may complete participant PPA Packets under defined participation scopes. A participant scope inherits the approved parent-event schedule, venue, and permit context where applicable, while its authority, scanners, attendance, and analytics remain limited to that scope. Required participant approval must be completed before participant-owned attendance operations become available.

Venue requirements depend on the event's location type. For a managed on-campus venue, Eventia resolves the responsible Venue Custodian and creates a required in-system venue-use task. The custodian may approve, request revision, or reject the request, and the Digital Permit cannot be issued until this task and all other permit-gating requirements are satisfied. A change to an approved managed venue reopens the venue-dependent review before a new permit version may be issued. For an off-campus venue, the organizer obtains confirmation from the external venue authority and uploads the required evidence. Online events do not require physical-venue confirmation, and participant organizations inherit the parent event's confirmed venue without repeating the process.

Eventia may compare a proposed schedule with venue usage recorded in the system to identify known conflicts. This comparison is advisory: the system does not maintain an authoritative reservation calendar, determine availability automatically, collect venue payments, or guarantee a conflict-free reservation.

3. Mobile QR Attendance and Processing

The mobile application allows authenticated and assigned scanner operators to record participant Time-In and Time-Out for an approved event and participation scope. Activation creates an event- and device-bound scanner session. When connectivity is weak or unavailable, prepared devices may store scans locally and synchronize them with the central system after connectivity returns.

The attendance process validates scanner authority, participant scope, event and session windows, duplicate or replayed submissions, and unresolved QR records. Valid scans from authorized devices are consolidated into official records using Earliest-In and Latest-Out rules. The system also supports configured multi-day or same-day event sessions and preserves pending offline records until the server confirms their synchronization.

4. Participant Profile, Attendance, and Evaluation Functions

Eligible participants may complete required profile and QR registration information, view permitted attendance history, and optionally answer event-specific evaluation forms containing rating items and an open-ended comment. Evaluation submission is tracked as a separate response status. Failure to submit an evaluation does not invalidate, remove, or alter an otherwise accepted attendance record.

5. Analytics and Reports

Authorized users may review event- and organization-level summaries derived from attendance, evaluation, participant, membership, scanner, and participation-scope records. Supported information may be filtered by relevant institutional and demographic categories and exported in PDF or spreadsheet form. These outputs document system-recorded indicators and may support, but do not independently determine, organizational assessment or recognition.

Evaluation comments remain available only to authorized users for direct review. The system does not perform automated sentiment classification or provide a conversational or natural-language analytics assistant.

6. Documentation and Functional Testing

The project includes technical and user documentation, operational requirements, and requirements-based functional testing of the web and mobile applications. Testing covers documented normal operations, validation, permissions, error handling, online and offline behavior, end-to-end workflows, defect correction, regression, and the scanner application's crash-recovery and local-data-retention boundary. Results are recorded in a traceable testing matrix with expected and actual outcomes and supporting evidence.

The project also includes a Deployment Planning and Readiness phase that produces deployment specifications, deployment diagram(s), and fallback procedures. This phase documents how a future deployment may be prepared and recovered; it does not include live production deployment, infrastructure provisioning, or production-data migration.

Functional testing establishes whether the tested build conforms to documented requirements under the recorded conditions. The project does not include a separate respondent-based software-quality, usability, user-acceptance, or operational-effectiveness study.

Out-of-Scope

The following functions and claims are excluded from the project:

• Complete Semestral Accomplishment Report generation. Eventia exports attendance, evaluation, and analytical records that may support a physical report, but it does not generate the complete institutional report or replace its required attachments and approvals.

• Replacement of institutional authority or all university procedures. Decisions and processes outside the configured Eventia workflow remain with the responsible offices.

• Authoritative facility reservation and venue operations. Eventia does not reserve facilities, guarantee availability, collect venue payments, or manage maintenance and facility operations.

• Financial, liquidation, inventory, asset, payroll, or compensation management. Proposal budget information may be recorded, but Eventia does not perform accounting or related transactions.

• Physical identification-card production, biometric verification, or continuous location tracking. The project does not issue IDs or use fingerprints, facial recognition, or real-time GPS monitoring for attendance.

• Unprepared or fully offline system operation. Offline attendance requires prior authorization, scanner activation, locally prepared event data, sufficient device storage, valid scan windows, and later server synchronization. Other centralized functions require network access.

• Automated interpretation of participant comments or autonomous administrative judgment. Authorized personnel remain responsible for reviewing written feedback, source records, and institutional decisions.

• Live production deployment and infrastructure provisioning. The study prepares deployment-readiness documentation but does not promise a production release, production-data migration, or continuing operation of institutional hosting infrastructure.

• Claims not measured by functional testing. The project does not establish reduced processing time or workload, usability, satisfaction, acceptance, adoption, learning outcomes, event effectiveness, or improved institutional decision-making. Such claims require separate empirical evaluation.

Limitations

People

System access depends on verified accounts, current organizational or institutional assignments, and the exact scope of an event or workflow task. Eventia can enforce recorded authority and preserve decisions, but it cannot independently grant institutional authority or ensure that responsible offices perform required actions outside the system.

Data

Reports and analytics are limited to information entered, uploaded, synchronized, or configured in Eventia. Missing, inaccurate, outdated, or externally maintained records may affect completeness and accuracy. The system stores only information required for its event-management functions and does not serve as a complete record of university operations.

Process

Eventia supports the configured proposal, permit, attendance, evaluation, and reporting processes. Activities performed entirely outside those workflows may not appear in its histories or outputs. Venue conflict checks and generated summaries remain assistive and require confirmation or interpretation by authorized personnel.

Hardware and Technical Conditions

The web system requires a compatible device, supported browser, deployed server, and network access. QR registration and attendance capture require camera-equipped devices; offline scanning additionally requires prior data preparation and available local storage. Performance may vary with device capability, server resources, network conditions, workload, file sizes, and the availability or limits of the external email service. The project does not include procurement or maintenance of institutional devices, networking equipment, printers, or server hardware.
