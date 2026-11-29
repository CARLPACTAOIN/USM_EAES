METHODOLOGY



Research Design


The project will use a developmental research design supported by requirements-based functional testing and deployment-readiness planning. The developmental component covers the orderly analysis, design, implementation, testing, correction, refinement, and preparation of deployment documentation for Eventia. Functional testing will verify whether the web and mobile functions operate according to the approved requirements, while deployment planning will document the proposed environment, component arrangement, and fallback procedures without treating live production deployment as part of the study.
Each test case will provide a defined goal, pre-condition, procedure, and expected result. The proponents will perform the documented steps, record the actual result, and classify the case as Passed, Failed, or Needs Revision. Failed or revised functions will be corrected and tested again.

Testing Personnel and Materials


The functional-testing procedure does not require a respondent sample because it verifies system behavior rather than collecting user ratings. The proponents will prepare, perform, and document the test cases. The adviser, panel members, or an authorized technical reviewer may examine the test plan and results for clarity and completeness.

Testing materials will include the approved functional requirements, the testable system build, representative role-based accounts, prepared non-identifying test data, supported web browsers, an Android test device or emulator, and the required web, database, queue, and mobile services.



Data Collection Procedure


The proponents will derive the test cases from the functional requirements and group them according to the principal Eventia workflows. Required accounts, records, event states, scanner assignments, connectivity conditions, controlled application interruptions, and local-storage failure conditions will be prepared before execution.
For each case, the tester will follow the documented steps and compare the observed behavior with the expected result. When a case fails or needs revision, the discrepancy will be recorded, corrected, and tested again. Only related tests will be repeated after a correction unless the change affects a shared or critical function.



Data Analysis Procedure


Functional-testing results will be analyzed by comparing the actual result with the expected result for each executed test case. A case will be recorded as Passed when the observed behavior satisfies the expected result, Failed when it does not, or Needs Revision when execution identifies a defect or unresolved condition that requires correction before a conformance decision can be made. Retested cases will preserve both the earlier and latest statuses.

Validity of the Testing Procedure


The testing procedure will be supported by linking each functional test case to an approved requirement or principal workflow. Clear pre-conditions, repeatable steps, and explicit expected results will be used so that another tester can repeat the procedure. The adviser, panel members, or an authorized technical reviewer may review the cases before execution.
The test plan will focus on representative normal, validation, permission, offline, synchronization, crash-recovery, local-data-retention, and error conditions. It will not attempt to test every possible combination of data, device, and user action. Features not available in the final testable build will be identified in the testing summary rather than reported as completed.



Ethical Consideration


Functional testing does not collect questionnaire responses or respondent ratings. However, privacy safeguards remain necessary because Eventia processes account, profile, proposal, attendance, and event-evaluation records. The proponents will use synthetic or non-identifying data whenever practicable and will use only authorized test accounts.
Screenshots, logs, exports, and test records will not unnecessarily expose names, QR values, credentials, access tokens, or private attachments. Test evidence will be accessible only to the proponents and authorized reviewers.


Project Development Approach


The project development approach outlines the structured process used by the proponents to transform the approved requirements into a functional and testable system. It guides the project through a series of connected phases while allowing necessary revisions to maintain alignment with the objectives and requirements of Eventia.


Design of the Project


Eventia will follow a five-phase Modified Waterfall Model. This model provides an orderly progression from requirements analysis through deployment planning and readiness while allowing a problem discovered in one phase to be returned to the appropriate preceding phase for correction. This approach suits Eventia because the web portal, API, mobile scanner application, and proposed deployment environment are closely connected, and a finding during design, implementation, testing, or readiness review may require a controlled revision.











 
Figure 4. Modified Waterfall Development Model for Eventia



Phase 1: Requirements Analysis


During Requirements Analysis, the proponents will identify the problems in the existing event-proposal, attendance, and event-evaluation processes. The project objectives, institutional rules, user roles, data requirements, scope boundaries, and approved product requirements will be reviewed.
The resulting System Requirements Specification will describe the observable functions of the system, including authentication, proposal processing, approval workflows, scanner assignment, attendance capture and synchronization, event evaluation, analytics, reports, and notifications. These requirements will guide the system design and functional test cases.
Phase 2: System Design


During System Design, the requirements will be translated into the system architecture, database structure, interfaces, workflows, and access boundaries. The proponents will prepare the relevant architecture, data, activity, class, and interface designs.
The design will define how the Laravel web portal and API, PostgreSQL database, Flutter scanner application, local SQLite storage, and background queue work together. It will also define the important relationships among proposals, approvals, event participation, scanner sessions, attendance, event evaluations, analytics, and reports.



Phase 3: Implementation


During Implementation, the approved design will be converted into a working web and mobile system. Development will cover the Laravel web portal and API, database structures, access controls, background processing, and the Flutter scanner application's activation, attendance capture, offline storage, and synchronization functions.
The modules will be integrated into an identifiable test build. A design problem discovered during implementation will be returned to System Design, while an unclear requirement will be returned to Requirements Analysis.

Phase 4: Testing and Refinement


During Testing and Refinement, the proponents will check the integrated build, correct identified defects, and repeat the affected tests until the principal workflows operate as expected.

Project Assessment and System Testing Plan


The system testing plan outlines the procedures for checking Eventia and its completed features. Three types of testing will be conducted: smoke testing, functional testing, and regression testing. Smoke testing will first verify that the essential functions operate correctly and that the build is stable enough for more detailed testing. Functional testing will then determine whether the principal web and mobile functions satisfy their documented requirements and produce the expected results. Regression testing will be performed after a correction or approved change by repeating the affected tests to confirm that previously working functions continue to operate correctly.
The test workload will remain appropriate for the capstone scope. The proponents will prepare approximately 8 to 12 smoke-test cases and 25 to 40 functional-test cases, depending on the features available in the final build. Regression testing will reuse only the cases affected by a correction.



Smoke Testing


Smoke testing will provide a short verification of the critical Eventia functions before detailed functional testing begins. If a critical smoke-test case fails, the affected build will be corrected before the remaining tests proceed.



Objectives of Smoke Testing


Smoke testing will confirm that the main web and mobile interfaces open, representative users can sign in, the principal modules are accessible, and the basic web-to-mobile attendance workflow can operate without a blocking error.



Roles to Be Tested


Representative accounts will be selected from the following role groups:
1.	OSA or system administrator;
2.	Organization administrator or event organizer;
3.	Institutional approver;
4.	Scanner Operator; and
5.	Student or event participant.


Test Environment


Web testing will use the approved test build in a supported version of Google Chrome or Microsoft Edge. Mobile testing will use a supported Android device or approved emulator. The required API, PostgreSQL database, background queue, file storage, and mobile local storage will be available during testing. Scanner cases will use online and offline conditions where required. Controlled force-stop, application restart, interrupted-synchronization, and local database write-failure conditions will be prepared for the applicable crash-recovery and retention cases.



Scope of Smoke Testing


The scope of smoke testing includes:
1.	Application Access and Security: Verifying that the Eventia web portal and mobile scanner application open without a blocking configuration or connection error.
2.	Institutional Login: Ensuring that representative authorized users can sign in and are redirected according to their account, role, and scope.
3.	Dashboard and Navigation: Checking that the appropriate dashboard loads and that the principal navigation options open their intended pages.
4.	Proposal Workspace: Verifying that an authorized organizer can open a proposal and save a basic draft change.
5.	Approval Task: Ensuring that an assigned approver can open a proposal-review task and view the permitted decision controls.
6.	Scanner Activation and Roster Loading: Checking that an assigned scanner operator can activate an eligible event assignment and load the correct event and participant roster.
7.	Attendance Capture and Offline Storage: Ensuring that a prepared Time-In or Time-Out scan can be captured and retained locally, including while offline.
8.	Attendance Synchronization: Verifying that a pending scan can be sent to the server and receive a synchronization result.
9.	Event Evaluation, Analytics, and Reports: Checking that an eligible attendee can open the approved event-evaluation form and that an authorized administrator can access analytics and generate a report.
10.	Logout: Ensuring that a web or scanner session can be ended successfully.








Table 1 lists the essential Eventia features included in smoke testing. A critical failure in one of these components must be corrected before detailed functional testing proceeds.
Feature	Scope	Module or Platform
Application access	System availability and basic security access	Web Portal and Mobile Scanner
Institutional login	Authentication and role redirection	Authentication Module
Dashboard and navigation	Dashboard loading and principal links	Web Portal
Proposal workspace	Proposal opening and draft saving	Proposal Module
Approval task	Assigned task access and controls	Workflow Module
Scanner activation	Assignment activation and roster loading	Mobile Scanner and API
Attendance capture	Time-In, Time-Out, and offline storage	Mobile Scanner
Attendance synchronization	Pending-scan upload and response	Mobile Scanner and API
Event evaluation and reports	Form, analytics, and report access	Evaluation and Reporting Modules
Logout	Session termination	Web Portal and Mobile Scanner
Table 1. Components to Be Tested in Eventia Through Smoke Testing






Test Plan for Functional Testing


The main goal of functional testing is to determine whether Eventia performs its principal functions according to the approved requirements. The cases will cover representative normal operations and important validation, permission, offline, synchronization, and error conditions.

Roles to Be Tested


1.	OSA or system administrator;
2.	Organization administrator, organizer, or participant-organization administrator;
3.	Institutional approver;
4.	Scanner Operator; and
5.	Student or event participant.

Scope of Functional Testing


The scope of functional testing includes:
1.	User Access: Testing institutional login, role-based access, organization-scope restrictions, and logout for the representative user roles.
2.	Profile and QR Registration: Verifying that a student can save valid profile and QR information and that invalid or duplicate information is rejected.
3.	Proposal, Venue, and Approval Workflow: Testing proposal draft saving, submission validation, assigned approval decisions, required Venue Custodian confirmation for managed on-campus venues, revision, resubmission, and Digital Permit availability.
4.	Participant Organization Workflow: Verifying participant invitation, participant packet access, inherited parent-event information, and restriction to the authorized participation scope.
5.	Scanner Assignment and Activation: Testing scanner-operator assignment, activation, invalid or revoked access, and loading of the correct participation-scoped roster.
6.	Attendance Capture, Offline Storage, and Crash Retention: Verifying Time-In and Time-Out capture, duplicate warnings, event-window restrictions, committed SQLite storage, retention after an application restart or controlled force-stop, and truthful failure feedback when a local write does not complete.
7.	Attendance Synchronization and Resolution: Testing synchronization after reconnection, interrupted-sync recovery, failed-record retry, duplicate prevention, pending-record retention, and earliest-Time-In/latest-Time-Out attendance resolution.
8.	Optional Event Evaluation: Verifying attendee eligibility, optional form submission, rejection of duplicate or late submissions, and preservation of attendance evidence, completion, and punctuality whether or not an evaluation is submitted.
9.	Analytics, Reports, and Notifications: Testing scoped deterministic analytics, separate attendance and evaluation-response indicators, authorized report generation, denial of unauthorized reports, and principal workflow notifications.

The interrupted-synchronization test will specifically check for records left in an in-progress synchronization state after an application interruption. If those records are not returned to a retryable state after restart, the case will be recorded as Needs Revision rather than reported as successful recovery.


Table 2, 3, 4, 5, and 6 identify the features assigned to each representative role. Features not listed in the approved testing scope will not be included in the planned functional test cases unless the scope is revised before execution.
Feature	Scope	Module
User access	Login, authorized pages, and logout	Authentication and Administration Modules
Proposal oversight	Proposal status and approval completion	Proposal and Workflow Modules
Analytics	Scoped attendance and event-evaluation summaries	Analytics Module
Report generation	Authorized PDF or spreadsheet output	Reporting Module
Table 2. Components to Be Tested Through Functional Testing for the OSA or System Administrator Role













Feature	Scope	Module
Proposal management	Draft, validation, and submission	Proposal Module
Revision workflow	Remarks, correction, and resubmission	Proposal and Workflow Modules
Participant workflow	Invitation, packet, and scoped access	Participation Module
Scanner assignment	Assignment creation and access control	Scanner Management Module
Table 3. Components to Be Tested Through Functional Testing for the Organizer or Participant Administrator Role


Feature	Scope	Module
Assigned task access	Opening only authorized review tasks	Workflow Module
Approval decision	Recording an allowed decision	Workflow Module
Revision request	Required remarks and returned proposal	Workflow Module
Venue confirmation	Required managed-venue decision and permit prerequisite	Workflow and Venue Modules
Table 4. Components to Be Tested Through Functional Testing for the Institutional Approver Role










Feature	Scope	Module
Scanner activation	Assignment and event-scope activation	Mobile Scanner and API
Roster loading	Participation-scoped roster access	Mobile Scanner and API
Attendance capture	Time-In, Time-Out, duplicate, and window checks	Mobile Scanner
Offline and synchronization	Local storage, retry, and upload	Mobile Scanner and API
Crash and retention recovery	Restart, force-stop, write failure, and pending-record retention	Mobile Scanner and API
Table 5. Components to Be Tested Through Functional Testing for the Scanner Operator Role


Feature	Scope	Module
Profile and QR	Profile completion and QR validation	Profile Module
Event evaluation	Eligibility, submission, and closing period	Evaluation Module
Attendance history	Accepted evidence, completion, and punctuality independent from evaluation	Attendance Module
Evaluation response	Optional submitted or not-submitted status	Evaluation and Reporting Modules
Table 6. Components to Be Tested Through Functional Testing for the Student or Event Participant Role



Functional Test Procedure


For each functional test case, the tester will:
1.	Prepare the required account, data, and system state.
2.	Confirm the stated pre-condition.
3.	Perform the documented steps.
4.	Compare the actual result with the expected result.
5.	Record the status as Passed, Failed, or Needs Revision.
6.	Correct and repeat the case when necessary.



Regression Testing


Regression testing will be limited to functions that may be affected by a correction. The corrected case will be repeated first, followed by directly related cases. For example, a correction to scanner synchronization may require the proponents to repeat offline storage, upload, duplicate protection, and attendance-resolution cases, but it will not require every proposal-management case to be executed again.



Test Cases in the Appendices


The detailed test cases are presented in the appendices. Appendix A, Test Cases for Smoke Testing, contains the cases used to verify that the essential functions are stable enough for detailed testing. Appendix B, Test Cases for Functional Testing, contains the cases used to verify the principal system requirements and role-based workflows. Appendix C, Regression Test Records, contains the records for affected cases repeated after a correction or approved change.



System Requirement Specification


Functional Requirements


1.	FR-01 Authentication, Access, and Logout. Eventia shall authenticate authorized institutional users and determine the interface and functions available to them according to their role and organizational scope. The system shall prevent unauthorized access and shall terminate protected access after the user logs out.
2.	FR-02 Profile and QR Information. Eventia shall allow an eligible user to complete or update the required profile and QR information. Valid information shall be saved, while missing, invalid, or duplicate information shall produce an appropriate validation message.
3.	FR-03 Event Proposal or PPA Packet. Eventia shall allow an authorized organizer to create, save, edit, complete, and submit the applicable event proposal or PPA packet. A draft shall remain editable, while a complete submission shall enter the required approval workflow.
4.	FR-04 Proposal, Venue, and Approval Review. Eventia shall allow assigned institutional approvers and authorized OSA personnel to review submitted proposal information and record an allowed decision. For every managed on-campus venue, the system shall assign the responsible Venue Custodian a required task that may be approved, returned for revision, or rejected. The system shall preserve the workflow history and remarks and shall make the Digital Permit available only after the Venue Custodian task and all other applicable permit-gating requirements are completed. Off-campus venues shall use confirmation evidence from the external venue authority, online events shall require no physical-venue task, and participant organizations shall inherit the parent event's confirmed venue.
5.	FR-05 Revision and Resubmission. Eventia shall allow an authorized organization to correct and resubmit proposal information returned for revision. The corrected submission shall return to the appropriate approval step without removing the earlier workflow history and remarks.
6.	FR-06 Participant Organization Workflow. Eventia shall allow an eligible participant organization to complete its required participation information under the appropriate parent event. The system shall preserve the relationship with the parent event and restrict the organization to its own participation scope.
7.	FR-07 Scanner Assignment and Activation. Eventia shall allow an authorized organizer to assign an eligible Scanner Operator to the correct event scope. The assigned operator shall be able to activate the authorized assignment on a compatible device and load the permitted roster, while invalid, revoked, expired, or out-of-scope access shall be rejected.
8.	FR-08 Attendance Capture, Offline Storage, and Retention. The mobile scanner shall allow an assigned Scanner Operator to record Time-In and Time-Out during the permitted event period. When connectivity is unavailable, the application shall retain accepted or unresolved scans locally in SQLite with the required event, scope, scan type, and timestamp information. The application shall report a capture as successfully saved only after the local insert completes. A committed scan shall remain available after a normal application crash, force-stop, or process restart, while a failed or uncommitted write shall not produce a false success message.
9.	FR-09 Attendance Synchronization and Resolution. Eventia shall synchronize pending attendance scans with the server, prevent duplicate official records, and retain failed or interrupted items for another attempt. A scan shall be marked synchronized only after server confirmation. The system shall use accepted scan records to determine attendance evidence, completion, and punctuality through the applicable Earliest-In and Latest-Out rules without depending on evaluation submission.
10.	FR-10 Optional Event-Evaluation Submission. Eventia shall allow an eligible attendee to optionally submit the approved event-evaluation form once within the permitted period. A permitted response shall be stored with its response status. Submitting or not submitting an evaluation shall not validate, invalidate, remove, or otherwise alter the attendee's attendance evidence, completion, or punctuality.
11.	FR-11 Analytics and Summaries. Eventia shall display deterministic attendance and event-evaluation summaries to authorized users. Attendance evidence, completion, punctuality, and evaluation response rates shall be presented as separate indicators. The displayed values shall correspond to the selected filters and the user's permitted event and organization scope.
12.	FR-12 Report Generation. Eventia shall allow an authorized user to generate the supported attendance or event-evaluation report in PDF or spreadsheet format. The report shall contain the correct scoped information, while an unauthorized request shall be rejected.
13.	FR-13 Notifications. Eventia shall create the principal notifications required by the tested proposal, approval, scanner, attendance, and event-evaluation workflows. Each notification shall be delivered or displayed to the intended authorized user.
Software Requirements Specification


Table 7 presents the minimum and recommended software specifications considered during development and deployment-readiness planning for the Eventia web portal and mobile scanner application.
Software	Minimum	Recommended
Operating System	Windows 10 (64-bit)	Windows 11 or later
Programming Language	PHP 8.2, Dart, JavaScript	PHP 8.4, Dart, JavaScript
Web Framework	Laravel 11	Laravel 12
Mobile Framework	Flutter 3.19	Flutter 3.24 or later
Database	PostgreSQL 15	PostgreSQL 16
Web Browser	Google Chrome, Edge	Google Chrome, Edge (Latest)
Queue Driver	Database Queue	Redis 7.0 or later
Export Utilities	DomPDF, PhpSpreadsheet	DomPDF, Laravel Excel
Development Tools	Visual Studio Code	Visual Studio Code, Android Studio
Table 7. Software Requirement Specification









Hardware Requirements Specification


Table 8 presents the minimum and recommended hardware specifications required for the development workstation, server hosting environment, and client computers accessing the system.
Hardware		Minimum	Recommended
Development Computer		Quad-Core CPU, 8 GB RAM, 256 GB SSD	6-Core CPU, 16 GB RAM, 512 GB SSD
Deployment Server		2 vCPU, 4 GB RAM, 20 GB SSD	4 vCPU, 8 GB RAM, 50 GB SSD
Client Computer		Dual-Core CPU, 4 GB RAM, 128 GB Storage	Quad-Core CPU, 8 GB RAM, 256 GB SSD
Network Connection		5 Mbps broadband or Wi-Fi	25+ Mbps broadband or Wi-Fi
Backup Storage		32 GB external storage	100+ GB cloud storage
Table 8. Hardware Requirement Specification







Table 9 presents the minimum and recommended mobile hardware specifications for handheld Android devices used during on-site attendance scanning.
Hardware	Minimum	Recommended
Mobile Device	Android smartphone (Android 8.0)	Android smartphone (Android 12 or later)
Processor & RAM	Quad-Core 1.5 GHz, 2 GB RAM	Octa-Core 2.0 GHz, 4 GB RAM
Camera	8 MP with autofocus	12+ MP with fast autofocus
Local Storage	16 GB internal (2 GB free space)	64+ GB internal (10+ GB free space)
Battery	3,000 mAh capacity	5,000 mAh capacity (or with power bank)
Connectivity	3G / 4G LTE or Wi-Fi	4G LTE / 5G, Wi-Fi
Table 9. Mobile Hardware Requirement Specification


Phase 5: Deployment Planning and Readiness


During Deployment Planning and Readiness, the proponents will document the proposed operating environment and evaluate whether the tested build has the information required for a future deployment. The phase will produce deployment specifications, deployment diagram(s), and fallback procedures covering the web portal and API, PostgreSQL database, queue and worker services, file and backup storage, network access, and the Android scanner application's offline and synchronization path.

Deployment Planning and Readiness Specifications


Tables 7, 8, and 9 list the general software, server, and client requirements. Table 10 presents the essential production setup for Eventia based on the deployment diagram. Secrets and institutional data are not included.

| Component | Proposed Specification | Purpose |
|---|---|---|
| Hosting | Institution-managed VPS or VM: 4 vCPU, 8 GB RAM, 100 GB NVMe SSD, 64-bit processor, and static public IP | Runs Eventia and its services. |
| Operating system | Updated Ubuntu Server 24.04 LTS (64-bit) | Provides a stable server platform. |
| Application and web server | PHP 8.4-FPM, Composer 2, Laravel 12, Sanctum 4, Socialite 5, and Nginx 1.24 | Runs the portal, API, and sign-in services. |
| Network security | `eaes.usm.edu.ph` over HTTPS port 443 with TLS 1.2 or 1.3; administrator-only SSH; private PostgreSQL and Redis access | Secures network access and data transfer. |
| Database | PostgreSQL 16.x, UTF-8, `Asia/Manila` timezone, password authentication, and SSL for remote hosting | Stores the main system records. |
| Queue workers | Redis 7.4, Predis 3, and Supervisor 4; two `attendance` workers and one `default` worker | Processes background tasks. |
| Scheduler | Laravel scheduler runs every minute through cron | Runs reminders, updates, cleanup, and recovery tasks. |
| Files and backups | 30 GB private storage; encrypted nightly off-server backups; retain 7 daily, 4 weekly, and 6 monthly copies | Protects files and database records. |
| Monitoring | Uptime and service monitoring; 80% disk alert; queue check every five minutes; readiness check before each release | Detects problems before they affect users. |

Table 10. Proposed Eventia Production Deployment Specification

This configuration is a proposed deployment baseline rather than a claim of completed production provisioning or proven capacity. The final host, certificate, backup account, and institutional service ownership must be approved before deployment, and the server baseline must be adjusted if load testing shows that the required scanner-synchronization workload cannot be sustained.

Deployment Diagram


The deployment diagram shows the relationships among the user browser, Android scanner device, local SQLite storage, Laravel web portal and API, PostgreSQL database, Redis queue and Laravel workers, persistent file storage, and backup storage. It distinguishes the online request path from the scanner's offline capture and later synchronization path. The diagram describes the proposed deployment topology and does not imply that the infrastructure has already been provisioned.

Fallback Procedures


The deployment-readiness documentation will include the following fallback procedures:
1.	If a release fails or produces a critical defect, stop the release and restore the last verified application build and compatible configuration.
2.	If the web portal, API, or database becomes unavailable, suspend centralized transactions, preserve available diagnostic evidence, restore service from the verified configuration and backup procedure, and confirm data integrity before normal access resumes.
3.	If the queue or worker service stops, preserve the authoritative source records in PostgreSQL, restore the worker, safely redispatch unfinished work when necessary, and verify that retry-safe processing does not duplicate accepted records.
4.	If network access is temporarily unavailable during an event, prepared scanner devices may continue authorized offline capture and synchronize committed records after connectivity returns.
5.	If synchronization is interrupted, retain pending, failed, or recoverable in-progress records locally and retry them using stable identifiers so that the backend can process replays idempotently.
6.	If an unsynchronized device is lost, cleared, uninstalled, or affected by unrecoverable storage corruption, escalate the incident for authorized review and manual evidence reconciliation. The study does not claim recovery of unsynced local-only records from these catastrophic cases.

Readiness evidence will consist of the completed specifications, reviewed deployment diagram(s), documented fallback steps, backup and restoration assumptions, and the results of the applicable functional tests. Actual production release approval and infrastructure operation remain outside the scope of this study.

Readiness findings that reveal an unresolved requirement, design issue, implementation defect, or failed test will return to the corresponding earlier phase. This phase prepares deployment documentation only; it does not include live production deployment, institutional infrastructure provisioning, production-data migration, or a claim of continuous production availability.













Project Design


User Interface Design

Figure 5 shows the login interface for Eventia, featuring institutional account access and the entry point for role-based redirection after successful authentication. 
 Figure 5. Login Interface for Eventia
Figure 6 shows the student profile interface where students complete profile details and register their ID QR information for attendance use.








Figure 7 shows the proposal workspace used by authorized organizers to prepare the Canonical PPA Packet, provide the applicable venue information or off-campus confirmation evidence, submit the proposal, monitor workflow tasks, and respond to revision requests. For a managed on-campus venue, the resulting workflow includes the required Venue Custodian task.






Figure 8 shows the assigned workflow-task interface where an authorized institutional approver reviews the proposal, records the permitted decision and remarks, and accesses the resulting approval evidence.






Figure 9 shows the scanner assignment interface where authorized administrators assign eligible scanners to approved event scopes.







Figure 10 shows the mobile scanner screen where an assigned Scanner Operator views available event assignments and activates a scanner session on the authorized device.
Figure 11 shows the mobile scanning interface used for QR or manual Time-In and Time-Out capture, including scanner status and local feedback.
Figure 12 shows the optional event-evaluation interface where eligible participants may answer event-specific Likert questions and submit comments within the allowed period.







Figure 13 shows the analytics dashboard for viewing attendance, evaluation, participant, and organization-level summaries according to user authorization. 
 
Figure 13. Analytics Dashboard Interface






Figure 14 shows the report export interface where authorized users generate attendance and evaluation reports in approved file formats.
 
Figure 14. Report Export Interface







Figure 15 shows the logout interface or account menu where authenticated users end their active session and return to the login screen.

Entity Relationship Diagram


The Entity Relationship Diagram shows the major entities and relationships used by Eventia, including users, colleges, programs, organizations, organization memberships, admin assignments, events, event days, event day sessions, participation scopes, scanner assignments, scanner sessions, raw scans, attendance records, evaluations, audit logs, notifications, and pending QR links. 

Use Case Diagram

Figure 17 presents the identity and personal self-service use cases for students. Actor may sign in using a USM institutional account, register or update their physical ID QR information, view their personal attendance history, and log out.
 
Figure 17. Identity and Personal Self-Service Use Case Diagram





Figure 18 presents the administrative and governance use cases involving OSA or Super Admin, organization advisers, and organization president. These include managing institutional master data, activating school years, submitting and verifying officer rosters, requesting officer changes, and recording authority overrides.

Figure 18. Officer and Organization Governance Use Case Diagram





Figure 19 shows how authorized organization administrators prepare and submit the event proposal and Canonical PPA Packet, create or invite applicable participation scopes, and respond to revision requests. Authorized participant-organization administrators manage only their assigned participation scopes and, where required, complete and submit a separate Participant PPA Packet linked to the approved parent event. Participant PPA Packets inherit applicable parent-event information and do not create an independent event proposal or Digital Permit.

Figure 19. Event Proposal and PPA Management Use Case Diagram

Figure 20 presents the use cases for the distinct institutional approval actors, including the Organization Head, Adviser, Department Chairperson, College Dean, Chief Security, OSA Reviewer, and Venue Custodian. For a managed on-campus venue, the Venue Custodian records a required approval, revision request, or rejection before the Digital Permit may be issued. Other assigned approvers perform only the decisions permitted by their task and scope.

Figure 20. Institutional Approval and Digital Permit Use Case Diagram




Figure 21 shows how Scanner Managers assign eligible Scanner and how Scanners activate device-bound sessions, load scoped rosters, capture QR or manual attendance entries, store scans offline, and synchronize captured scans. Server-side attendance resolution remains an internal system process rather than a Scanner Operator goal.
 
Figure 21. Scanner and Attendance Management Use Case Diagram









Figure 22 presents the use cases for attendees and authorized administrative actors in optionally submitting evaluations, viewing evaluation-response status separately from attendance, reviewing deterministic scoped analytics, filtering reports, and exporting authorized PDF or spreadsheet files.
 
Figure 22. Evaluation, Analytics, and Reporting Use Case Diagram











Class Diagram


The class diagram presents the principal system objects and their relationships. It includes the objects needed for user access, administrative authority, event proposal management, scanner assignment, attendance processing, optional evaluations, deterministic analytics, exports, and notifications.

Activity Diagram


Figure 24 shows how a user signs in using an institutional account, how the system validates the account and determines the user's access, and how a first-time student completes the required profile and QR registration before being directed to the appropriate portal.
Figure 25 shows how an authorized OSA user creates or revises a draft template, configures its process steps and rules, validates the configuration, publishes an immutable version, and retires or replaces it for future submissions.
Figure 26 shows how an organizer prepares and submits the Canonical PPA Packet, after which the system validates the submission, binds it to an applicable published template, creates a workflow run, and assigns the initial institutional workflow tasks.
Figure 27 shows how assigned institutional approvers review workflow tasks, record dashboard decisions, request corrections when needed, support correction and resubmission in the same workflow run, and complete the approval path required before OSA final approval and Digital Permit issuance. For a managed on-campus venue, this path includes a required Venue Custodian decision and reopens the venue-dependent task when an approved venue is amended.
Figure 28 shows how an authorized administrator selects an approved event and participation scope, chooses an eligible scanner account, and submits the assignment. The system validates the administrator's authority, event and scope status, and scanner eligibility before creating or rejecting the assignment.
Figure 29 shows how an assigned Scanner Operator signs in to the mobile application, selects an available event assignment, activates a device-bound scanner session, and downloads the authorized participant roster for online or offline attendance capture.
Figure 30 shows how an assigned Scanner Operator selects Time-In or Time-Out mode and scans a participant's QR code or enters a student identifier. The system checks the event window, duplicate status, and locally available roster, then saves a recognized or unresolved scan locally and displays the corresponding result only after the local write completes.
Figure 31 shows how an assigned Scanner Operator synchronizes pending attendance scans when connectivity is available. The system validates the scanner session and participation scope, rejects duplicate or invalid submissions, stores accepted raw scans, resolves recognized participants, computes official attendance records, and returns the synchronization result. An interrupted attempt must leave committed local scans recoverable for retry without duplicating backend attendance.
Figure 32 shows how an eligible student may open an event evaluation, complete the rating questions and comment field, and submit one response within the allowed evaluation period. The system validates and stores a permitted response while keeping evaluation-response status independent from attendance evidence, completion, and punctuality.
Figure 33 shows how an authorized administrator reviews an unresolved QR record, searches for and selects the corresponding student or flags the record as an unaccredited participant, and submits the decision. The system validates the administrator's scope, records the resolution, and updates the related attendance data when applicable.
Figure 34 shows how an authorized administrator selects an event or organizational scope, applies the available analytics filters, reviews the resulting attendance and evaluation summaries, and requests an authorized PDF or spreadsheet export from the system.
Project Cost Estimation


Table 11 presents the itemized estimated project expenditures incurred during the development, deployment-readiness planning, requirements-based functional testing, and documentation of Eventia.
Items	Estimated Cost (PHP)
Development tools and software services	2,000.00
Internet connectivity and communication expenses	1,000.00
Printing and reproduction of manuscript, appendices, and forms	3,500.00
Testing materials and documentation supplies	1,500.00
Transportation and miscellaneous project expenses	1,000.00
Total	9,000.00
Table 11. Project Cost Estimate

Gantt Chart


The Gantt chart will present the project schedule from requirements gathering and planning through design, development, testing and refinement, deployment planning and readiness, documentation, and final manuscript preparation.
