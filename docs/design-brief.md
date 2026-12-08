# BTA-SPOT — Lost & Found Design Brief

## About the system
BTA-SPOT is a campus Lost & Found app. Students report items they have lost, browse items that have been found, and claim found items by proving ownership. Administrators review those claims and approve or reject them. Student registrations are reviewed before the account can be used.

## Who uses it
- **Students** — register, wait for account approval, log in, manage their profile, submit lost reports, submit claims, and check notifications.
- **Account Reviewers** — review student registrations and their student ID images, then approve or reject the account.
- **Administrators** — manage found items, review and approve or reject claims, oversee lost reports, and can also review student registrations.
- **Super Administrators** — all administrator work plus administrator account management and settings.

## Student screens

### Register & Login
Create an account with name, student number, email, phone, and password. Phone numbers may use `09XXXXXXXXX` or `+639XXXXXXXXX` and are stored as entered. Students must also upload their student ID as proof that they are a student. Registration is submitted for review; the student cannot log in until the account is approved. Approval and rejection are sent through the student's preferred contact channel (email or SMS). A rejected student can register again with the same student number. The student ID image is available to reviewers while the registration is pending and is purged after approval, after rejection, and after claim handling.

### Browse Found Items
A list of found items that are currently unclaimed. Each item shows a title, short description, category, where it was found, and date found. Students can search or filter and tap an item to see details.

### Submit a Lost Report
Report an item that was lost. Includes category, title, description, where it was lost, date and time lost, contact info (email or phone), contact preference (email or SMS), and optional photos. The date and time lost cannot be in the future. After submitting, the system checks found items and shows possible matches.

### Potential Matches
After a student submits a lost report, the system automatically compares it against found items and lists possible matches. These are found items that might be the student's lost item. The student can view the list of matches for their report and remove any match that is not relevant.

When a potential match is found, the system notifies the student through their preferred contact channel (email or SMS). Whether this also appears as an in-app notification is up to the design.

### My Lost Reports
A history of the student’s own lost reports with title, status, and date created. The report code stays visible as a reference, but the student selects a report from the account history instead of entering a code. Students can view details or cancel an active report.

### Submit a Claim
To claim a found item, the student answers built-in questions about the item (for example: item description, physical characteristics, item contents, unique identifiers). They can also attach an optional photo as further proof of ownership. An administrator reviews the answers and photo before approving or rejecting the claim.

### My Claims
A history of the student’s claims with item title, status (Pending, Approved, or Rejected), and date submitted. The claim code stays visible as a reference, but the student selects a claim from the account history instead of entering a code. Students can open claim details and the evidence they submitted.

### Notifications
A simple list of in-app notifications. Each item shows a short message, what it relates to, and whether it is unread or read.

### Profile
View and edit name, student number, email, phone number, and default contact preference.

## Administrator screens

### Dashboard
Overview of pending claims, active lost reports, and unclaimed found items.

### Manage Found Items
List, add, and edit found items. Mark items as claimed or archived. The date and time found cannot be in the future.

### Review Claims
Open claims waiting for review. See the claimant’s answers to the ownership questions and any attached photo. Approve or reject the claim and record who reviewed it and when.

### Manage Lost Reports
View student lost reports and mark them as resolved or cancelled.

### Review Student Registrations
Open the queue of pending student registrations. See the student's details and uploaded ID image. Approve the account so the student can log in, or reject it so the student can register again. Approval and rejection send a notice through the student's preferred contact channel.

### Role Management
There are three administrator roles: Super Admin, Admin, and Account Reviewer. The Account Reviewer can review student registrations and view student accounts and ID images, but cannot review claims, manage items, change settings, or manage administrators. Super Admin can manage all administrator accounts.

### Settings (placeholder)
A settings area exists for future notification integrations. Keep this minimal or mark it as coming soon.

## Not in scope for this design round
- Detailed system settings or API key configuration
- Email verification flows
- How matching or notifications work behind the scenes