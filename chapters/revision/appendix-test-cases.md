# Appendix A. Test Cases for Smoke Testing

## Test Cases for Smoke Testing

The following cases verify that the essential Eventia functions are stable enough for detailed functional testing.

### Test Case No. ST-01. Web Login and Dashboard

| Field | Details |
|---|---|
| Goal | Verify that an authorized user can log in and open the correct dashboard. |
| Pre-condition | An active institutional test account exists. |
| Steps to Reproduce | Open Eventia.<br>Sign in using the test account. |
| Expected Result | The user is authenticated and redirected to the dashboard for the account's role and scope. |

### Test Case No. ST-02. Proposal Workspace and Draft Save

| Field | Details |
|---|---|
| Goal | Verify that an organizer can open a proposal and save a draft change. |
| Pre-condition | The organizer has an editable test proposal. |
| Steps to Reproduce | Open the proposal.<br>Change one valid field.<br>Save and reopen it. |
| Expected Result | The proposal opens successfully and retains the saved change. |

### Test Case No. ST-03. Assigned Approval Task

| Field | Details |
|---|---|
| Goal | Verify that an assigned approver can open a proposal-review task. |
| Pre-condition | An available task is assigned to the test approver. |
| Steps to Reproduce | Sign in as the approver.<br>Open the assigned task. |
| Expected Result | The task displays the proposal information and permitted decision controls. |

### Test Case No. ST-04. Scanner Login and Assignment List

| Field | Details |
|---|---|
| Goal | Verify that an assigned scanner can log in and view an eligible assignment. |
| Pre-condition | The scanner account has an active assignment. |
| Steps to Reproduce | Open the mobile application.<br>Sign in.<br>Open the assignment list. |
| Expected Result | The eligible event assignment is displayed. |

### Test Case No. ST-05. Scanner Activation and Roster

| Field | Details |
|---|---|
| Goal | Verify that an eligible assignment can be activated and its roster loaded. |
| Pre-condition | The scanner is online and an eligible assignment is listed. |
| Steps to Reproduce | Select the assignment.<br>Activate the scanner session.<br>Load the roster. |
| Expected Result | The correct event, participation scope, and roster are displayed. |

### Test Case No. ST-06. Basic Attendance Capture

| Field | Details |
|---|---|
| Goal | Verify that a prepared attendance scan can be captured. |
| Pre-condition | The scanner session is active and the scan window is open. |
| Steps to Reproduce | Select Time-In.<br>Scan a valid test QR code. |
| Expected Result | A success message appears and the scan is stored locally. |

### Test Case No. ST-07. Offline Attendance Storage

| Field | Details |
|---|---|
| Goal | Verify that a scan can be stored without connectivity. |
| Pre-condition | Event data and roster are loaded, and the device is offline. |
| Steps to Reproduce | Scan an eligible test QR code.<br>Open the pending-scan list. |
| Expected Result | The scan is stored locally and shown as pending synchronization. |

### Test Case No. ST-08. Attendance Synchronization

| Field | Details |
|---|---|
| Goal | Verify that a pending scan can be sent to the server. |
| Pre-condition | A pending test scan exists and connectivity is available. |
| Steps to Reproduce | Start synchronization.<br>Review the result. |
| Expected Result | The server responds and the local synchronization state is updated without a fatal error. |

### Test Case No. ST-09. Event-Evaluation Form

| Field | Details |
|---|---|
| Goal | Verify that an eligible attendee can open the approved form. |
| Pre-condition | The event-evaluation period is open for the test attendee. |
| Steps to Reproduce | Sign in as the attendee.<br>Open the event-evaluation form. |
| Expected Result | The approved rating questions and comment field are displayed. |

### Test Case No. ST-10. Analytics and Report Access

| Field | Details |
|---|---|
| Goal | Verify that an authorized administrator can open analytics and generate a report. |
| Pre-condition | The test event contains attendance or event-evaluation data. |
| Steps to Reproduce | Open the event analytics.<br>Select a supported report format. |
| Expected Result | Analytics load and the selected report is generated without a blocking error. |

# Appendix B. Test Cases for Functional Testing

## Test Cases for Functional Testing

### Authentication and Access

### Test Case No. FT-01. Valid Institutional Login

| Field | Details |
|---|---|
| Goal | Verify login using an authorized institutional account. |
| Pre-condition | An active institutional test account exists. |
| Steps to Reproduce | Open Eventia.<br>Complete institutional sign-in. |
| Expected Result | The user is authenticated and redirected according to the account state, role, and scope. |

### Test Case No. FT-02. Unauthorized Email Domain

| Field | Details |
|---|---|
| Goal | Verify that a non-institutional account is rejected. |
| Pre-condition | A test account outside the approved institutional domain exists. |
| Steps to Reproduce | Attempt to sign in using the account. |
| Expected Result | Access is rejected and no authorized session is created. |

### Test Case No. FT-03. Organization Scope Restriction

| Field | Details |
|---|---|
| Goal | Verify that an administrator cannot access another organization's protected record. |
| Pre-condition | The account is authorized for only one of two test organizations. |
| Steps to Reproduce | Sign in.<br>Attempt to open the other organization's protected proposal or report. |
| Expected Result | Access is denied and protected information is not displayed. |

### Test Case No. FT-04. Logout

| Field | Details |
|---|---|
| Goal | Verify that logout ends protected access. |
| Pre-condition | The user is signed in. |
| Steps to Reproduce | Select Logout.<br>Attempt to return to a protected page or session. |
| Expected Result | The user returns to the login screen and the terminated session cannot access protected functions. |

### Profile and QR Registration

### Test Case No. FT-05. Valid Profile and QR Registration

| Field | Details |
|---|---|
| Goal | Verify that valid profile and QR information can be saved. |
| Pre-condition | The authenticated student has not completed registration. |
| Steps to Reproduce | Enter valid academic-profile data.<br>Scan the prepared QR code.<br>Save. |
| Expected Result | The profile is saved and the QR information is linked to the student account. |

### Test Case No. FT-06. Invalid or Duplicate QR

| Field | Details |
|---|---|
| Goal | Verify that invalid or already assigned QR information is rejected. |
| Pre-condition | A duplicate or invalid test QR value is available. |
| Steps to Reproduce | Enter or scan the QR value.<br>Attempt to save. |
| Expected Result | The conflicting QR information is not saved and a validation message appears. |

### Proposal and Approval Workflow

### Test Case No. FT-07. Draft Save and Incomplete Submission

| Field | Details |
|---|---|
| Goal | Verify that an incomplete proposal can be saved but not submitted. |
| Pre-condition | The organizer has opened a new proposal. |
| Steps to Reproduce | Enter only part of the required information.<br>Save the draft.<br>Attempt to submit it. |
| Expected Result | The draft is saved, submission is blocked, and missing requirements are identified. |

### Test Case No. FT-08. Complete Proposal Submission

| Field | Details |
|---|---|
| Goal | Verify that a complete proposal enters the correct workflow. |
| Pre-condition | All required proposal and supporting information is complete. |
| Steps to Reproduce | Review the proposal.<br>Select Submit.<br>Open the workflow view. |
| Expected Result | One workflow is created and the first eligible tasks become available. |

### Test Case No. FT-09. Assigned Approval Decision

| Field | Details |
|---|---|
| Goal | Verify that an assigned approver can approve an available task. |
| Pre-condition | An available task is assigned to the test approver. |
| Steps to Reproduce | Open the task.<br>Review the proposal.<br>Submit an approval. |
| Expected Result | The decision is recorded and the next eligible workflow state is updated. |

### Test Case No. FT-10. Unauthorized Approval Decision

| Field | Details |
|---|---|
| Goal | Verify that an unassigned user cannot decide a task. |
| Pre-condition | The task is assigned to a different approver. |
| Steps to Reproduce | Sign in as the unassigned user.<br>Attempt to submit a decision. |
| Expected Result | The action is denied and the task remains unchanged. |

### Test Case No. FT-11. Revision and Resubmission

| Field | Details |
|---|---|
| Goal | Verify the proposal revision and resubmission workflow. |
| Pre-condition | An assigned approver can review the proposal. |
| Steps to Reproduce | Request revision with remarks.<br>Sign in as the organizer.<br>Correct and resubmit the proposal. |
| Expected Result | Remarks are preserved, the same workflow is retained, and the appropriate task is reopened. |

### Test Case No. FT-12. Digital Permit Gate

| Field | Details |
|---|---|
| Goal | Verify that the permit is released only after required approvals. |
| Pre-condition | A test proposal can be observed before and after final approval. |
| Steps to Reproduce | Attempt download before approvals are complete.<br>Complete required approvals.<br>Attempt download again. |
| Expected Result | The first attempt is blocked; the approved versioned permit is available after final approval. |

### Participant Organization Workflow

### Test Case No. FT-13. Participant Packet and Inherited Information

| Field | Details |
|---|---|
| Goal | Verify that an invited participant organization can open its packet. |
| Pre-condition | The parent event has invited the participant organization. |
| Steps to Reproduce | Sign in as the participant administrator.<br>Open the participating event and packet. |
| Expected Result | The correct participant scope opens with inherited parent-event information. |

### Test Case No. FT-14. Participant Scope Restriction

| Field | Details |
|---|---|
| Goal | Verify that a participant administrator cannot manage another participant scope. |
| Pre-condition | Two participant organizations exist and the account belongs to only one. |
| Steps to Reproduce | Attempt to open or modify the other participant organization's records. |
| Expected Result | Access is denied and no other-scope record is changed. |

### Scanner Assignment and Roster

### Test Case No. FT-15. Valid Scanner Assignment and Activation

| Field | Details |
|---|---|
| Goal | Verify scanner assignment and device-bound activation. |
| Pre-condition | The event scope is approved and an eligible scanner account exists. |
| Steps to Reproduce | Assign the scanner.<br>Sign in on the mobile application.<br>Activate the assignment. |
| Expected Result | The correct assignment activates and creates an event-scoped scanner session. |

### Test Case No. FT-16. Invalid or Revoked Assignment

| Field | Details |
|---|---|
| Goal | Verify that an invalid assignment cannot be activated. |
| Pre-condition | The assignment is revoked, expired, or otherwise ineligible. |
| Steps to Reproduce | Sign in as the affected scanner.<br>Attempt activation. |
| Expected Result | Activation is rejected and no active scanner session is created. |

### Test Case No. FT-17. Participation-Scoped Roster

| Field | Details |
|---|---|
| Goal | Verify that a scanner receives only its authorized roster. |
| Pre-condition | The event has two scopes with different prepared members. |
| Steps to Reproduce | Activate one scope.<br>Load its roster.<br>Compare it with the prepared membership. |
| Expected Result | Only participants authorized for the activated scope are displayed. |

### Attendance Capture and Offline Storage

### Test Case No. FT-18. Valid Time-In and Time-Out

| Field | Details |
|---|---|
| Goal | Verify valid Time-In and Time-Out capture. |
| Pre-condition | The session is active, the participant is eligible, and the scan window is open. |
| Steps to Reproduce | Capture a Time-In.<br>Switch mode.<br>Capture a Time-Out. |
| Expected Result | Separate correctly typed scan records are stored for the same participant and scope. |

### Test Case No. FT-19. Duplicate Scan

| Field | Details |
|---|---|
| Goal | Verify that an immediate duplicate does not create an unintended record. |
| Pre-condition | A valid Time-In was just captured. |
| Steps to Reproduce | Scan the same participant again in Time-In mode. |
| Expected Result | A duplicate warning appears or the repeated capture is prevented. |

### Test Case No. FT-20. Capture Outside the Scan Window

| Field | Details |
|---|---|
| Goal | Verify that a new scan is rejected outside the permitted window. |
| Pre-condition | The event window has not opened or has already ended. |
| Steps to Reproduce | Attempt to scan a prepared participant QR code. |
| Expected Result | The capture is rejected with an appropriate event-window message. |

### Test Case No. FT-21. Offline Capture Persistence

| Field | Details |
|---|---|
| Goal | Verify that an offline scan survives an application restart. |
| Pre-condition | The roster is loaded, the scan window is open, and the device is offline. |
| Steps to Reproduce | Capture a scan.<br>Close and reopen the application.<br>Inspect pending scans. |
| Expected Result | The scan remains stored locally and available for synchronization. |

### Attendance Synchronization and Resolution

### Test Case No. FT-22. Synchronization After Reconnection

| Field | Details |
|---|---|
| Goal | Verify that a pending offline scan synchronizes after reconnection. |
| Pre-condition | A pending scan exists and the synchronization grace period is open. |
| Steps to Reproduce | Restore connectivity.<br>Start synchronization.<br>Review the result. |
| Expected Result | The scan is marked synchronized only after server confirmation. |

### Test Case No. FT-23. Replayed Scan

| Field | Details |
|---|---|
| Goal | Verify that replaying the same scan does not duplicate official attendance. |
| Pre-condition | The scan has already been accepted by the server. |
| Steps to Reproduce | Submit the same scan identifier again.<br>Inspect official attendance. |
| Expected Result | The replay is handled safely and no duplicate official record is created. |

### Test Case No. FT-24. Failed Synchronization Retry

| Field | Details |
|---|---|
| Goal | Verify that an unconfirmed scan remains available for retry. |
| Pre-condition | A pending scan and a controlled failure condition exist. |
| Steps to Reproduce | Attempt synchronization.<br>Inspect the local status.<br>Remove the failure and retry. |
| Expected Result | The scan remains pending or failed until the server confirms successful processing. |

### Test Case No. FT-25. Earliest-In and Latest-Out Resolution

| Field | Details |
|---|---|
| Goal | Verify the official attendance calculation from multiple scans. |
| Pre-condition | Multiple accepted Time-In and Time-Out scans exist for one participant and session. |
| Steps to Reproduce | Process the scans.<br>Open the official attendance record. |
| Expected Result | The record uses the earliest valid Time-In and latest valid Time-Out. |

### Event Evaluation

### Test Case No. FT-26. Valid Evaluation and Attendance Gate

| Field | Details |
|---|---|
| Goal | Verify valid submission and the attendance-validity update. |
| Pre-condition | The attendee is eligible, has not submitted, and the evaluation period is open. |
| Steps to Reproduce | Complete the approved form.<br>Submit it.<br>Review attendance validity. |
| Expected Result | One response is stored and attendance becomes valid according to the evaluation-gate rule. |

### Test Case No. FT-27. Invalid Evaluation Submission

| Field | Details |
|---|---|
| Goal | Verify rejection of a duplicate, ineligible, or late submission. |
| Pre-condition | The attendee already submitted, is ineligible, or the evaluation period is closed. |
| Steps to Reproduce | Attempt to submit the event-evaluation form. |
| Expected Result | The submission is rejected and no duplicate or unauthorized response is created. |

### Analytics, Reports, and Notifications

### Test Case No. FT-28. Scoped Analytics

| Field | Details |
|---|---|
| Goal | Verify that analytics follow the selected authorized scope. |
| Pre-condition | Prepared data exist in authorized and unauthorized scopes. |
| Steps to Reproduce | Open analytics.<br>Apply prepared filters.<br>Review the results. |
| Expected Result | Values match the selected authorized scope and do not expose other-scope records. |

### Test Case No. FT-29. Report Authorization and Generation

| Field | Details |
|---|---|
| Goal | Verify authorized generation and unauthorized denial of a report. |
| Pre-condition | A prepared report exists for one permitted and one unpermitted scope. |
| Steps to Reproduce | Generate the permitted PDF or spreadsheet.<br>Attempt to generate the unpermitted report. |
| Expected Result | The permitted report contains the correct scoped data, while the other request is denied. |

### Test Case No. FT-30. Workflow Notification

| Field | Details |
|---|---|
| Goal | Verify notification of a principal proposal-workflow action. |
| Pre-condition | A prepared action should notify an organizer or approver. |
| Steps to Reproduce | Perform the action.<br>Sign in as the recipient.<br>Open the notification. |
| Expected Result | The correct recipient receives the notification and can open the authorized related record. |

# Appendix C. Regression Test Records

Regression testing will repeat only the smoke or functional cases affected by a correction or approved change.

## Regression Test Record Template

| Field | Details |
|---|---|
| Regression Record No. | RT-____ |
| Correction or Change |  |
| Related Original Test Case |  |
| Related Cases to Repeat |  |
| Reason for Regression Test |  |
| Steps to Reproduce | ____________________<br>____________________<br>____________________ |
| Expected Result |  |
| Retest Date |  |
| Tester |  |
