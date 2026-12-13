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

## Limits of this installation

There is no public internet address for students. Online card payments, Moodle sign-in and live course access have not been enabled. Exams, certification, attendance notifications and instructor marks entry are still pending. Importing a CSV does not create login credentials. Do not use real student documents or accept real payments in this installation.
