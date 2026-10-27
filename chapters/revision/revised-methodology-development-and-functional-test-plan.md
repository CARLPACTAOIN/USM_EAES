# Revised Methodology, Development Procedure, and Functional Test Plan

## Methodology

This chapter presents the methodology and project-development procedure used for Eventia: USM Event Attendance and Evaluation System. It explains how the requirements are analyzed, translated into a system design, implemented in the web portal and mobile scanner application, and verified through testing. It also presents the functional requirements and the testing plan used to determine whether the completed functions produce their expected results.

## Research Design

The project will use a developmental research design supported by requirements-based functional testing. The developmental component covers the orderly analysis, design, implementation, testing, correction, and refinement of Eventia. Functional testing will verify whether the web and mobile functions operate according to the approved requirements.

Each test case will provide a defined goal, pre-condition, procedure, and expected result. The proponents will perform the documented steps, record the actual result, and classify the case as Passed, Failed, or Needs Revision. Failed or revised functions will be corrected and tested again.

## Testing Personnel and Materials

The functional-testing procedure does not require a respondent sample because it verifies system behavior rather than collecting user ratings. The proponents will prepare, perform, and document the test cases. The adviser, panel members, or an authorized technical reviewer may examine the test plan and results for clarity and completeness.

Testing materials will include the approved functional requirements, the testable system build, representative role-based accounts, prepared non-identifying test data, supported web browsers, an Android test device or emulator, and the required web, database, queue, and mobile services.


## Data Collection Procedure

The proponents will derive the test cases from the functional requirements and group them according to the principal Eventia workflows. Required accounts, records, event states, scanner assignments, and connectivity conditions will be prepared before execution.

For each case, the tester will follow the documented steps and compare the observed behavior with the expected result. When a case fails or needs revision, the discrepancy will be recorded, corrected, and tested again. Only related tests will be repeated after a correction unless the change affects a shared or critical function.

## Data Analysis Procedure

The results will be analyzed by comparing the actual and expected result of each test case. The following categories will be used:

**Table X. Functional Testing Result Categories**

| Status | Interpretation |
|---|---|
| Passed | The actual result satisfies the expected result. |
| Failed | The actual result does not satisfy the expected result. |
| Needs Revision | A defect or incomplete condition must be corrected before a final result can be assigned. |

The final testing summary will report the number of test cases under each category. Retested cases will show the original result and the latest result so that the correction can be verified.

## Validity of the Testing Procedure

The testing procedure will be supported by linking each functional test case to an approved requirement or principal workflow. Clear pre-conditions, repeatable steps, and explicit expected results will be used so that another tester can repeat the procedure. The adviser, panel members, or an authorized technical reviewer may review the cases before execution.

The test plan will focus on representative normal, validation, permission, offline, synchronization, and error conditions. It will not attempt to test every possible combination of data, device, and user action. Features not available in the final testable build will be identified in the testing summary rather than reported as completed.

## Ethical Considerations

Functional testing does not collect questionnaire responses or respondent ratings. However, privacy safeguards remain necessary because Eventia processes account, profile, proposal, attendance, and event-evaluation records. The proponents will use synthetic or non-identifying data whenever practicable and will use only authorized test accounts.

Screenshots, logs, exports, and test records will not unnecessarily expose names, QR values, credentials, access tokens, or private attachments. Test evidence will be accessible only to the proponents and authorized reviewers.

## Project Development

### Design of the Project

Eventia will follow a **Modified Waterfall Model**. This model provides an orderly progression from requirements analysis to testing while allowing a problem discovered in one phase to be returned to the appropriate preceding phase for correction. This approach suits Eventia because the web portal, API, and mobile scanner application are closely connected, and a finding during design, implementation, or testing may require a controlled revision.

**Figure X. Modified Waterfall Development Model for Eventia**

```mermaid
flowchart TD
    A[Requirements Analysis] --> B[System Design]
    B --> C[Implementation]
    C --> D[Testing and Refinement]
    B -. requirement clarification .-> A
    C -. design correction .-> B
    D -. software correction .-> C
```

### Phase 1: Requirements Analysis

During Requirements Analysis, the proponents will identify the problems in the existing event-proposal, attendance, and event-evaluation processes. The project objectives, institutional rules, user roles, data requirements, scope boundaries, and approved product requirements will be reviewed.

The resulting System Requirements Specification will describe the observable functions of the system, including authentication, proposal processing, approval workflows, scanner assignment, attendance capture and synchronization, event evaluation, analytics, reports, and notifications. These requirements will guide the system design and functional test cases.

### Phase 2: System Design

During System Design, the requirements will be translated into the system architecture, database structure, interfaces, workflows, and access boundaries. The proponents will prepare the relevant architecture, data, activity, class, and interface designs.

The design will define how the Laravel web portal and API, PostgreSQL database, Flutter scanner application, local SQLite storage, and background queue work together. It will also define the important relationships among proposals, approvals, event participation, scanner sessions, attendance, event evaluations, analytics, and reports.

### Phase 3: Implementation

During Implementation, the approved design will be converted into a working web and mobile system. Development will cover the Laravel web portal and API, database structures, access controls, background processing, and the Flutter scanner application's activation, attendance capture, offline storage, and synchronization functions.

The modules will be integrated into an identifiable test build. A design problem discovered during implementation will be returned to System Design, while an unclear requirement will be returned to Requirements Analysis.

### Phase 4: Testing and Refinement

During Testing and Refinement, the proponents will check the integrated build, correct identified defects, and repeat the affected tests until the principal workflows operate as expected.

#### Project Assessment and System Testing Plan

The system testing plan outlines the procedures for checking Eventia and its completed features. Three types of testing will be conducted: smoke testing, functional testing, and regression testing. Smoke testing will first verify that the essential functions operate correctly and that the build is stable enough for more detailed testing. Functional testing will then determine whether the principal web and mobile functions satisfy their documented requirements and produce the expected results. Regression testing will be performed after a correction or approved change by repeating the affected tests to confirm that previously working functions continue to operate correctly.

The test workload will remain appropriate for the capstone scope. The proponents will prepare approximately 8 to 12 smoke-test cases and 25 to 40 functional-test cases, depending on the features available in the final build. Regression testing will reuse only the cases affected by a correction.

#### Smoke Testing

Smoke testing will provide a short verification of the critical Eventia functions before detailed functional testing begins. If a critical smoke-test case fails, the affected build will be corrected before the remaining tests proceed.

##### Objectives of Smoke Testing

Smoke testing will confirm that the main web and mobile interfaces open, representative users can sign in, the principal modules are accessible, and the basic web-to-mobile attendance workflow can operate without a blocking error.

##### Roles to Be Tested

Representative accounts will be selected from the following role groups:

1. OSA or system administrator;
2. Organization administrator or event organizer;
3. Institutional approver;
4. Assigned scanner; and
5. Student or event participant.

##### Test Environment

Web testing will use the approved test build in a supported version of Google Chrome or Microsoft Edge. Mobile testing will use a supported Android device or approved emulator. The required API, PostgreSQL database, background queue, file storage, and mobile local storage will be available during testing. Scanner cases will use online and offline conditions where required.

##### Scope of Smoke Testing

The scope of smoke testing includes:

1. **Application Access and Security:** Verifying that the Eventia web portal and mobile scanner application open without a blocking configuration or connection error.

2. **Institutional Login:** Ensuring that representative authorized users can sign in and are redirected according to their account, role, and scope.

3. **Dashboard and Navigation:** Checking that the appropriate dashboard loads and that the principal navigation options open their intended pages.

4. **Proposal Workspace:** Verifying that an authorized organizer can open a proposal and save a basic draft change.

5. **Approval Task:** Ensuring that an assigned approver can open a proposal-review task and view the permitted decision controls.

6. **Scanner Activation and Roster Loading:** Checking that an assigned scanner can activate an eligible event assignment and load the correct event and participant roster.

7. **Attendance Capture and Offline Storage:** Ensuring that a prepared Time-In or Time-Out scan can be captured and retained locally, including while offline.

8. **Attendance Synchronization:** Verifying that a pending scan can be sent to the server and receive a synchronization result.

9. **Event Evaluation, Analytics, and Reports:** Checking that an eligible attendee can open the approved event-evaluation form and that an authorized administrator can access analytics and generate a report.

10. **Logout:** Ensuring that a web or scanner session can be ended successfully.

**Table X. Components to Be Tested in Eventia Through Smoke Testing**

| Feature | Scope | Module or Platform |
|---|---|---|
| Application access | System availability and basic security access | Web Portal and Mobile Scanner |
| Institutional login | Authentication and role redirection | Authentication Module |
| Dashboard and navigation | Dashboard loading and principal links | Web Portal |
| Proposal workspace | Proposal opening and draft saving | Proposal Module |
| Approval task | Assigned task access and controls | Workflow Module |
| Scanner activation | Assignment activation and roster loading | Mobile Scanner and API |
| Attendance capture | Time-In, Time-Out, and offline storage | Mobile Scanner |
| Attendance synchronization | Pending-scan upload and response | Mobile Scanner and API |
| Event evaluation and reports | Form, analytics, and report access | Evaluation and Reporting Modules |
| Logout | Session termination | Web Portal and Mobile Scanner |

Table X lists the essential Eventia features included in smoke testing. A critical failure in one of these components must be corrected before detailed functional testing proceeds.

#### Test Plan for Functional Testing

The main goal of functional testing is to determine whether Eventia performs its principal functions according to the approved requirements. The cases will cover representative normal operations and important validation, permission, offline, synchronization, and error conditions.

##### Roles to Be Tested

1. OSA or system administrator;
2. Organization administrator, organizer, or participant-organization administrator;
3. Institutional approver;
4. Assigned scanner; and
5. Student or event participant.

##### Scope of Functional Testing

The scope of functional testing includes:

1. **User Access:** Testing institutional login, role-based access, organization-scope restrictions, and logout for the representative user roles.

2. **Profile and QR Registration:** Verifying that a student can save valid profile and QR information and that invalid or duplicate information is rejected.

3. **Proposal and Approval Workflow:** Testing proposal draft saving, submission validation, assigned approval decisions, revision, resubmission, and Digital Permit availability.

4. **Participant Organization Workflow:** Verifying participant invitation, participant packet access, inherited parent-event information, and restriction to the authorized participation scope.

5. **Scanner Assignment and Activation:** Testing scanner assignment, activation, invalid or revoked access, and loading of the correct participation-scoped roster.

6. **Attendance Capture and Offline Storage:** Verifying Time-In and Time-Out capture, duplicate warnings, event-window restrictions, offline storage, and retention after an application restart.

7. **Attendance Synchronization and Resolution:** Testing synchronization after reconnection, failed-record retry, duplicate prevention, and earliest-Time-In/latest-Time-Out attendance resolution.

8. **Event Evaluation:** Verifying attendee eligibility, form submission, rejection of duplicate or late submissions, and the attendance-validity update.

9. **Analytics, Reports, and Notifications:** Testing scoped analytics, authorized report generation, denial of unauthorized reports, and principal workflow notifications.

**Table X. Components to Be Tested Through Functional Testing for the OSA or System Administrator Role**

| Feature | Scope | Module |
|---|---|---|
| User access | Login, authorized pages, and logout | Authentication and Administration Modules |
| Proposal oversight | Proposal status and approval completion | Proposal and Workflow Modules |
| Analytics | Scoped attendance and event-evaluation summaries | Analytics Module |
| Report generation | Authorized PDF or spreadsheet output | Reporting Module |

**Table X. Components to Be Tested Through Functional Testing for the Organizer or Participant Administrator Role**

| Feature | Scope | Module |
|---|---|---|
| Proposal management | Draft, validation, and submission | Proposal Module |
| Revision workflow | Remarks, correction, and resubmission | Proposal and Workflow Modules |
| Participant workflow | Invitation, packet, and scoped access | Participation Module |
| Scanner assignment | Assignment creation and access control | Scanner Management Module |
| Event results | Authorized analytics and reports | Analytics and Reporting Modules |

**Table X. Components to Be Tested Through Functional Testing for the Institutional Approver Role**

| Feature | Scope | Module |
|---|---|---|
| Assigned task access | Opening only authorized review tasks | Workflow Module |
| Approval decision | Recording an allowed decision | Workflow Module |
| Revision request | Required remarks and returned proposal | Workflow Module |

**Table X. Components to Be Tested Through Functional Testing for the Assigned Scanner Role**

| Feature | Scope | Module |
|---|---|---|
| Scanner activation | Assignment and event-scope activation | Mobile Scanner and API |
| Roster loading | Participation-scoped roster access | Mobile Scanner and API |
| Attendance capture | Time-In, Time-Out, duplicate, and window checks | Mobile Scanner |
| Offline and synchronization | Local storage, retry, and upload | Mobile Scanner and API |

**Table X. Components to Be Tested Through Functional Testing for the Student or Event Participant Role**

| Feature | Scope | Module |
|---|---|---|
| Profile and QR | Profile completion and QR validation | Profile Module |
| Event evaluation | Eligibility, submission, and closing period | Evaluation Module |
| Attendance validity | Evaluation-gate result | Attendance and Evaluation Modules |

The functional-testing tables identify the features assigned to each representative role. Features not listed in the approved testing scope will not be included in the planned functional test cases unless the scope is revised before execution.

##### Functional Test Procedure

For each functional test case, the tester will:

1. Prepare the required account, data, and system state.
2. Confirm the stated pre-condition.
3. Perform the documented steps.
4. Compare the actual result with the expected result.
5. Record the status as Passed, Failed, or Needs Revision.
6. Correct and repeat the case when necessary.

#### Regression Testing

Regression testing will be limited to functions that may be affected by a correction. The corrected case will be repeated first, followed by directly related cases. For example, a correction to scanner synchronization may require the proponents to repeat offline storage, upload, duplicate protection, and attendance-resolution cases, but it will not require every proposal-management case to be executed again.

#### Test Cases in the Appendices

The detailed test cases are presented in the appendices. **Appendix A, Test Cases for Smoke Testing**, contains the cases used to verify that the essential functions are stable enough for detailed testing. **Appendix B, Test Cases for Functional Testing**, contains the cases used to verify the principal system requirements and role-based workflows. **Appendix C, Regression Test Records**, contains the records for affected cases repeated after a correction or approved change.

## System Requirements Specification

The System Requirements Specification defines the principal observable functions that will guide implementation and functional testing. Related operations are grouped to keep the requirements and testing workload manageable.

### Functional Requirements

**Table X. Summary of Functional Requirements**

| ID | Functional Requirement | Expected System Result |
|---|---|---|
| FR-01 | Authenticate authorized institutional users, apply their role and scope, and terminate their session through logout. | The user reaches only the permitted interface and loses protected access after logout. |
| FR-02 | Allow an eligible user to complete or update the required profile and QR information. | Valid information is saved and invalid or duplicate information produces an appropriate message. |
| FR-03 | Allow an authorized organizer to create, save, complete, and submit the applicable event proposal or PPA packet. | A draft is saved or a complete submission enters the required approval workflow. |
| FR-04 | Allow assigned institutional approvers and OSA to review a submitted proposal, record an allowed decision, and return required revisions. | The workflow status, remarks, approval history, and permit availability are updated correctly. |
| FR-05 | Allow an authorized organization to revise and resubmit returned proposal information without removing the earlier workflow history. | The corrected submission re-enters the appropriate approval step and preserves previous records. |
| FR-06 | Allow eligible participant organizations to complete their required participation information and access only their own event scope. | Participant records remain linked to the parent event and isolated from other organization scopes. |
| FR-07 | Allow an authorized organizer to assign an eligible scanner and allow the scanner to activate the correct event assignment and roster. | A valid assignment activates successfully, while invalid, revoked, or out-of-scope access is rejected. |
| FR-08 | Allow the mobile scanner to capture Time-In and Time-Out records during the permitted event period and retain pending records while offline. | Valid or unresolved scans are stored locally with the required event, scope, type, and time information. |
| FR-09 | Synchronize pending scans, prevent duplicate official attendance records, retain failed items for retry, and compute the appropriate attendance result. | Confirmed scans are processed once, failed items remain recoverable, and official attendance reflects the accepted records. |
| FR-10 | Allow an eligible attendee to submit the approved event-evaluation form once within the permitted period. | The response is stored and the attendee's attendance validity is updated according to the system rule. |
| FR-11 | Display authorized attendance and event-evaluation summaries using the applicable filters. | The displayed values correspond to the selected authorized event and organization scope. |
| FR-12 | Generate the supported attendance or event-evaluation report for an authorized user. | The correct PDF or spreadsheet file is produced and unauthorized requests are rejected. |
| FR-13 | Create the principal proposal, approval, scanner, attendance, or event-evaluation notifications required by the tested workflows. | The intended authorized user receives the applicable notification. |

These grouped requirements will be used to prepare the detailed functional test cases. A requirement or optional feature not available in the final testable build will be identified in the testing summary.

### Functional Requirements in Narrative Form

The following presents the same functional requirements in narrative form for use when a tabular presentation is not preferred.

1. **FR-01 Authentication, Access, and Logout.** Eventia shall authenticate authorized institutional users and determine the interface and functions available to them according to their role and organizational scope. The system shall prevent unauthorized access and shall terminate protected access after the user logs out.

2. **FR-02 Profile and QR Information.** Eventia shall allow an eligible user to complete or update the required profile and QR information. Valid information shall be saved, while missing, invalid, or duplicate information shall produce an appropriate validation message.

3. **FR-03 Event Proposal or PPA Packet.** Eventia shall allow an authorized organizer to create, save, edit, complete, and submit the applicable event proposal or PPA packet. A draft shall remain editable, while a complete submission shall enter the required approval workflow.

4. **FR-04 Proposal Review and Approval.** Eventia shall allow assigned institutional approvers and authorized OSA personnel to review submitted proposal information and record an allowed decision. The system shall update the workflow status, preserve the approval history and remarks, and make the permit available only after the required approvals are completed.

5. **FR-05 Revision and Resubmission.** Eventia shall allow an authorized organization to correct and resubmit proposal information returned for revision. The corrected submission shall return to the appropriate approval step without removing the earlier workflow history and remarks.

6. **FR-06 Participant Organization Workflow.** Eventia shall allow an eligible participant organization to complete its required participation information under the appropriate parent event. The system shall preserve the relationship with the parent event and restrict the organization to its own participation scope.

7. **FR-07 Scanner Assignment and Activation.** Eventia shall allow an authorized organizer to assign an eligible scanner to the correct event scope. The assigned scanner shall be able to activate the valid assignment and load the permitted roster, while invalid, revoked, expired, or out-of-scope access shall be rejected.

8. **FR-08 Attendance Capture and Offline Storage.** The mobile scanner shall allow an assigned scanner to record Time-In and Time-Out during the permitted event period. When connectivity is unavailable, the application shall retain valid or unresolved scans locally with the required event, scope, scan type, and timestamp information.

9. **FR-09 Attendance Synchronization and Resolution.** Eventia shall synchronize pending attendance scans with the server, prevent duplicate official records, and retain failed items for another attempt. The system shall use the accepted scan records to determine the appropriate official attendance result.

10. **FR-10 Event-Evaluation Submission.** Eventia shall allow an eligible attendee to submit the approved event-evaluation form once within the permitted period. A valid response shall be stored, and the attendee's attendance validity shall be updated according to the applicable system rule.

11. **FR-11 Analytics and Summaries.** Eventia shall display attendance and event-evaluation summaries to authorized users. The displayed values shall correspond to the selected filters and the user's permitted event and organization scope.

12. **FR-12 Report Generation.** Eventia shall allow an authorized user to generate the supported attendance or event-evaluation report in PDF or spreadsheet format. The report shall contain the correct scoped information, while an unauthorized request shall be rejected.

13. **FR-13 Notifications.** Eventia shall create the principal notifications required by the tested proposal, approval, scanner, attendance, and event-evaluation workflows. Each notification shall be delivered or displayed to the intended authorized user.
