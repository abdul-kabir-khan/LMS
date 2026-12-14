# Using LMS2 on this computer

This is the local demonstration system. Use sample names and documents while trying it. The database starts with a catalog, four batches and 12 sample students. Courses and fees can be changed from the staff panel. Changes persist when Docker restarts.

## Open LMS2

1. Open Docker Desktop and wait until it is running.
2. Double-click **Start LMS2.cmd** in the LMS2 folder. It opens [the institute website](http://localhost:8082). The other project on port 8080 is separate.
3. Open [staff sign-in](http://localhost:8082/admin) and use **admin@example.test**. In the [local settings file](../.env), copy only the value after `SUPER_ADMIN_PASSWORD=` on line 24, without any surrounding quotes. Keep that file private. Editing this value doesn't change an existing account.
4. Keep a second, private browser window for [the applicant](http://localhost:8082/apply). This avoids mixing the staff and student sessions.

## Try a complete admission

| Step | What to do | What to check |
|---|---|---|
| 1 | Open [Diploma in Information Technology](http://localhost:8082/catalog/dit-101). Register a sample applicant with a unique address such as learner01@example.test. | Open the verification email in [local mail](http://localhost:8026). Copy its link into the applicant window. Local mail stays on this computer. |
| 2 | Sign in as the verified applicant, fill out the application and submit it. | The applicant can track the application at [My status](http://localhost:8082/apply/status). |
| 3 | In the staff window, open **Applications**, review the submission, approve it and issue an offer for a batch with space. | The offer reserves a place until it expires or the applicant responds. |
| 4 | Accept the offer in the applicant window. | The status page should show a student number, course and batch. The student uses the same sign-in as before admission. |
| 5 | In the staff window open **Invoices**, choose the enrollment and issue an invoice. Select one payment or a schedule of 3, 6 or 12 installments. | Refresh the applicant page to see the invoice total, balance and next amount due. |
| 6 | On the invoice choose **Record payment**. Enter the amount in rupees, cash or bank, a date and a reference. Choose **Issue receipt**. | Refresh the applicant page to see the payment and download its PDF. A partial payment reduces the balance. A full payment shows **Paid in full**. Refunds require a separate authorized approver. |

For example, the sample DIT-101 course costs Rs 45,000. If you choose three installments and record Rs 15,000, the student should see Rs 30,000 left. A receipt link lasts ten minutes. Refresh the status page to get a new one.

**Other tools** · Use **Students** for search and CSV import. The [contact page](http://localhost:8082/contact) sends enquiries to the local mailbox. Open [system health](http://localhost:8082/health) if pages or mail stop responding. If Docker has stopped, restart it and run the launcher again. Do not reset Docker or delete its volumes to troubleshoot.

## Try attendance

1. Sign in to the staff panel as the existing administrator and open **Academics → Attendance**, or open [the class register](http://localhost:8082/teaching). An instructor uses [Instructor sign-in](http://localhost:8082/teaching/login) with an active, verified instructor account assigned to a batch. The administrator can preview the workflow without creating another account.
2. Choose the class date or use **Next teaching day**. The initial demonstration timetable starts on 14 December 2026. Opening a future class shows a preview. The form opens at the class start time in the branch's time zone.
3. Choose **Absent**, **Late** or **Excused** for exceptions, then **Mark remaining present**. Review the counter and press **Save attendance**. A complete register marks the class as held. Reopen it to correct a mistake. If someone else saved first, reload and check their changes before saving again.
4. A student linked through admission sees the next class and their own attendance history under [My status](http://localhost:8082/apply/status). A late arrival counts as attended. An excused class does not affect the percentage. A warning appears below the branch threshold, which defaults to 75%.

**Class check-in** · During the first 30 minutes of a scheduled class, open **Show class check-in code**. A signed-in student can scan and confirm once. Reload the register to see the proposed present marks. Check these before saving. A scan alone does not count toward the official percentage. The local address on this computer cannot be reached from a separate phone. Use the manual register here until the portal has a network address reachable by students.

## Try exams and certificates

1. Open [Exams and results](http://localhost:8082/teaching/results) as an administrator. Choose a sample batch. Add a final exam worth 100% with a maximum of 50 marks. For two exams, tick **partial plan** on the first and use weights such as 40% and 60%.
2. Enter a mark for each student or type `absent`. Instructors see their assigned batches. Save a draft to continue later. **Submit and lock** is available for exams dated today or earlier. A branch administrator can reopen a submission with a reason before publication.
3. Review the batch and grade boundaries. The initial minimums are 80, 70, 60 and 50 percent for A through D. Absence scores zero. A grade below D fails. Enable **Require a separate reviewer to publish results** on the course if the person entering or submitting marks must hand off to another reviewer.
4. **Publication is final.** Check the roster and marks first. Publish to release result cards and queue notices. Students with verified accounts can read class notifications and download their own result card from [My status](http://localhost:8082/apply/status).
5. Use **Issue certificate** for a passing student with recorded attendance at or above the branch minimum and cleared fees. An unpriced enrollment needs a fee decision first. Open the verification link to see the name, course, date and validity. To correct a certificate, revoke with a reason, correct the underlying record and reissue. The old serial remains revoked. Student PDF links expire after ten minutes. Refresh the page to obtain new links.

## Check daily office work

Open the [staff dashboard](http://localhost:8082/admin). Your account permissions determine which totals appear.

- Occupied seats count active enrollments in planned or active batches with a capacity limit. Reserved offers appear separately. Monthly intake counts new, non-cancelled enrollments through today.
- Select **Documents expiring within 30 days** to see affected students. Open each student’s documents for the expiry date. Students see their own dates in **My status**. The daily check queues one reminder per document, expiry date and verified account, including documents due today. A changed expiry date becomes eligible when it enters the window.
- The overdue total counts distinct issued invoices with an unpaid installment beyond the branch grace period. One invoice with multiple late installments counts once.

## Download a report

Sign in as staff and choose **Institute → Institute reports**. Select a branch, course, date range and optionally a batch. Choose **Show report** after changing the filters. Admissions counts the current stage of applications opened during those dates. Enrollments lists students by enrollment date. Attendance uses held sessions in that period. Learning progress uses the most recent available Moodle reading in the period. Finance summary exports the branch ledger totals in paisa. Divide by 100 for rupees.

To check unpaid fees, open [Outstanding fees by age](http://localhost:8082/admin/reports?type=aging). Choose a branch and optionally a course or batch. This report uses today's date in the branch time zone and shows live balances in rupees. Each unpaid installment counts once. Amounts due today are current. Older invoices with no schedule count once on their invoice due date.

**Invoices to review** counts invoices where the unpaid schedule, payment records or ledger balance disagree. A zero overall difference can hide two opposite errors. If a warning appears, compare the invoices and receipts with the Finance reconciliation report before collecting a disputed balance. The report changes no records.

Staff with export permission can download CSV or Excel. The outstanding fees export stores amounts in paisa. Refresh the page after ten minutes for fresh links. Treat these files as private student records.

## Practice courses

Double-click **Start Moodle Practice.cmd** and open [My courses](http://localhost:8093/my/courses.php). Choose a username below and copy the contents of the corresponding private password file. Use a separate browser window in private mode for a second account.

| Username | Private password file | What you can try |
|---|---|---|
| learner | [Learner password](../.tools/moodle-build/learner-key) | Open Web Development Fundamentals to build a web page. Open Diploma in Information Technology to practise spreadsheet totals. |
| instructor | [Instructor password](../.tools/moodle-build/instructor-key) | Open either course, review activity completion under Reports and turn on edit mode to add material. |
| admin | [Administrator password](../.tools/moodle-build/admin-key) | Manage this practice site. Keep this account for administration. |

Opening the exercise marks it as viewed. Both exercises have already been opened to test the sample learner. This records a visit and awards no marks. The practice site is separate from the institute. It has no live student credentials, payment connection or automatic sign-in from LMS2.

## Backups

On a normal launch, **Start LMS2.cmd** checks whether a verified local backup exists for the UTC day. **Backup LMS2.cmd** creates another copy on demand. Look for the verified folder inside **LMS2 Backups** in your Windows user folder. The recovery key is in **.lms2/recovery.key** in your Windows user folder. Keep a separate secure copy of that key away from the backup. See the [recovery instructions](LOCAL_RECOVERY.md) before moving data to another computer. The practice site has separate storage.

## Install the portal

In a supported browser, open [My status](http://localhost:8082/apply/status) and use the browser's install option. The shortcut opens the student account. Offline mode shows a connection reminder. Reconnect to submit work or view records.

## Limits of this installation

There is no public internet address for students. Online card payments, Moodle sign-in and live course access have not been enabled. Academic emails go to the local test mailbox. Importing a CSV does not create login credentials. Do not use real student documents or accept real payments in this installation.
