# Dental Patient Records and Scheduling System – Admin Portal

A comprehensive, secure, and modern Admin Module for a Web-Based Dental Clinic Patient Records and Scheduling System built with PHP, HTML5, CSS3, JavaScript, and MySQL.

Designed specifically to run locally using **MAMP on macOS** (and compatible with MAMP on Windows).

---

## 1. Modular Directory Structure (Frontend & Backend Segregation)

The project is segregated into two primary layers: `backend/` and `frontend/`. 

Inside `frontend/`, each feature retains its own dedicated folder holding its corresponding PHP, CSS, and JavaScript files together:

```text
c:/MAMP/htdocs/dental_clinic/
├── backend/                     # BACKEND LAYER (Server logic, Database, Config)
│   ├── config/
│   │   ├── database.php         # PDO database connection & MAMP port auto-detection
│   │   └── session.php          # Session auth guard, CSRF security, role authorization
│   └── database/
│       └── setup.sql            # Complete MySQL schema & initial seed data
├── frontend/                    # FRONTEND LAYER (Modular UI & Feature Folders)
│   ├── shared/
│   │   ├── header.php           # Shared top header, brand badges & profile pill
│   │   ├── sidebar.php          # Responsive sidebar navigation (10 menu items)
│   │   ├── footer.php           # Shared layout footer & flash toast dispatcher
│   │   ├── shared.css           # Modern dental clinic theme variables, tables, modals
│   │   └── shared.js            # Modal handlers, live table search filters, toasts
│   ├── login/                   # 1. Admin Authentication Module
│   │   ├── login.php            # Login page, server-side role validation, session regeneration
│   │   ├── login.css            # Modular login page styling
│   │   └── login.js             # Show/hide password & client validation
│   ├── logout/
│   │   └── logout.php           # Secure session destruction & audit logging
│   ├── dashboard/               # 2. Admin Dashboard Module
│   │   ├── dashboard.php        # 8 summary metric cards, today's visits, status chart, recent patients
│   │   ├── dashboard.css        # Dashboard card and chart styling
│   │   └── dashboard.js         # Animated progress bars & live clinic clock
│   ├── users/                   # 3. User Management Module
│   │   ├── users.php            # User CRUD, role assignment, status toggling, reset password
│   │   ├── users.css            # User management styling & role badges
│   │   └── users.js             # User modal populators & role filtering
│   ├── patients/                # 4. Patient Management Module
│   │   ├── patients.php         # Patient registration, profiles, archive/restore, print
│   │   ├── patients.css         # Patient profile layout & printable summary styling
│   │   └── patients.js          # Patient modal population & print triggers
│   ├── appointments/            # 5. Appointment Management Module
│   │   ├── appointments.php     # Booking, table & 7-day calendar views, conflict check
│   │   ├── appointments.css     # Calendar grid and appointment chips styling
│   │   └── appointments.js      # Calendar switcher, time calculations & status modals
│   ├── schedules/               # 6. Dentist Schedule Management Module
│   │   ├── schedules.php        # Dentist practice hours, break times, slot duration
│   │   ├── schedules.css        # Schedule cards grid styling
│   │   └── schedules.js         # Timing validation & schedule editor
│   ├── dental_records/          # 7. Dental Records Oversight Module
│   │   ├── dental_records.php   # Clinical documentation, diagnosis, prescriptions, print
│   │   ├── dental_records.css   # Treatment record cards & details layout
│   │   └── dental_records.js    # Record summary inspection & print action
│   ├── reports/                 # 8. Reports & Printing Module
│   │   ├── reports.php          # 7 report types, date filters, CSV export, print layout
│   │   ├── reports.css          # Report chips & printable sheet styling
│   │   └── reports.js           # Date range presets (Today, Week, Month) & print trigger
│   ├── logs/                    # 9. Activity Logs Module
│   │   ├── logs.php             # Immutable activity audit logs & IP address tracking
│   │   ├── logs.css             # Audit action pills & details text formatting
│   │   └── logs.js              # Action category filtering & search
│   ├── settings/                # 10. Settings & Diagnostics Module
│   │   ├── settings.php         # Clinic info configuration, admin password update, MAMP diagnostics
│   │   ├── settings.css         # Settings cards & diagnostics table styling
│   │   └── settings.js          # Password change validation
│   ├── dentist/                 # DENTIST ROLE CLINICAL PORTAL
│   │   ├── shared/              # Dentist header, 9-item clinical sidebar, footer, dentist.css
│   │   ├── dashboard/           # Summary cards (Today's Appts, Assigned Patients, Pending Records)
│   │   ├── appointments/        # Dentist schedule management, status updates & consultation triggers
│   │   ├── patients/            # Assigned patient directory & comprehensive clinical profile
│   │   ├── dental_charts/       # Interactive FDI Odontogram (Permanent 11-48 & Primary 51-85)
│   │   ├── diagnoses/           # Chief complaints, clinical examination findings, amendments
│   │   ├── treatment_records/   # Treatment plans & completed procedures with materials/prescriptions
│   │   ├── patient_history/     # Chronological patient history timeline (printable)
│   │   └── profile/             # Dentist credentials & working practice hours editor
│   ├── receptionist/            # RECEPTIONIST ROLE FRONT DESK PORTAL
│   │   ├── shared/              # Receptionist header, 10-item sidebar, footer, receptionist.css
│   │   ├── dashboard/           # 6 real-time KPI cards, today schedule, fast check-in, recent patients
│   │   ├── patients/            # Patient registration, duplicate detection, demographic profile, directory
│   │   ├── appointments/        # Appointment calendar (day/week/month), manage bookings, status history log
│   │   ├── checkin/             # Dedicated check-in workflow, live waiting queue with timers, walk-ins
│   │   └── profile/             # Receptionist account management & secure password updates
│   ├── cashier/                 # CASHIER ROLE BILLING & PAYMENTS PORTAL
│   │   ├── shared/              # Cashier header, 7-item sidebar, footer, cashier.css
│   │   ├── dashboard/           # Real-time collections today, outstanding balance, paid/unpaid counters, payment channels
│   │   ├── payments/            # Record payment (search patient/bill, multi-channel payment, duplicate check), transaction history & void/reversal modal
│   │   ├── balances/            # Patient financial ledgers, status filters, balance breakdown modal, itemized service charges
│   │   ├── receipts/            # Official receipt registry, reprint counter tracking, clean browser printable receipt
│   │   ├── reports/             # Collection reports by date range, payment method breakdown, cashier performance, CSV export
│   │   └── profile/             # Cashier terminal credentials & secure password updates
│   ├── patient/                 # PATIENT ROLE CLIENT PORTAL
│   │   ├── shared/              # Patient header, sidebar with unread badge, footer, patient.css
│   │   ├── dashboard/           # Summary KPI cards (Requests, Pending, Approved, Completed, Cancelled), upcoming visit alert, quick actions
│   │   ├── appointments/        # Appointments directory (Tabbed: Approved, Pending, History), full detail modal, cancellation workflow
│   │   │   └── request.php      # Online appointment booking with real-time AJAX slot availability & conflict prevention
│   │   ├── notifications/       # In-app notifications feed, mark-read actions, automated reminder schedule tracking (24h & 2h)
│   │   ├── records/             # Personal treatment records, dental examination notes, prescriptions, tooth numbers
│   │   ├── billing/             # Personal invoice list, payment transaction history with official receipt links
│   │   └── profile/             # Personal contact & demographic information editor, password change, Google linking status
│   └── index.php                # Frontend entry router
├── index.php                    # Root entry router (forwards to frontend)
├── .env.example                 # Template for environment variables (Google OAuth credentials)
└── README.md                    # Setup documentation & developer guide
```

---

## 2. Accessing the Application

1. Make sure Apache and MySQL are running in MAMP.
2. Open your browser to:
   * `http://localhost/dental_clinic/` (or `http://localhost:8888/dental_clinic/` on macOS MAMP default)

### 3. Demo Login Credentials

| Role | Username / Identifier | Password | Default Redirect Portal |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin` | `admin123` | `frontend/dashboard/dashboard.php` |
| **Dentist (Orthodontist)** | `dr.smith` | `admin123` | `frontend/dentist/dashboard/dashboard.php` |
| **Dentist (Endodontist)** | `dr.reyes` | `admin123` | `frontend/dentist/dashboard/dashboard.php` |
| **Receptionist** | `receptionist` | `admin123` | `frontend/receptionist/dashboard/dashboard.php` |
| **Cashier** | `cashier` | `admin123` | `frontend/cashier/dashboard/dashboard.php` |
| **Patient (Demo Client)** | `patient.demo` | `admin123` | `frontend/patient/appointments/appointments.php` |

---

## 4. Google OAuth 2.0 & Patient Registration

### A. Patient Self-Registration (`register.php`)
- Patients can self-register at `frontend/login/register.php` (linked from the main login page).
- Collects: First Name, Middle Name (optional), Last Name, Email, Mobile Number, Date of Birth, Gender, Address, Password, and Terms Agreement.
- Validates field requirements, duplicate email rejection against `users`, mobile format, and bcrypt password hashing.
- Atomically creates both a `users` account (`role = 'Patient'`) and linked `patients` record within a database transaction.
- Newly registered patients immediately appear in Admin, Dentist, Receptionist, and Cashier rosters with the **Portal User** badge.

### B. Google Sign-In for Patient Clients (`Continue with Google`)
- Follows official OpenID Connect / OAuth 2.0 specifications.
- Endpoints used:
  - Auth: `https://accounts.google.com/o/oauth2/v2/auth`
  - Token: `https://oauth2.googleapis.com/token`
  - UserInfo: `https://www.googleapis.com/oauth2/v3/userinfo`
- Scopes requested: `openid`, `email`, `profile`.
- CSRF protection: Generates a cryptographically secure random `state` and OpenID `nonce` stored in the session and verified in `google_callback.php`.
- **Anti-Staff Hijacking Safeguard:** If a verified Google email matches an existing staff account (Admin, Dentist, Receptionist, Cashier), automatic login or demotion is strictly prohibited. The system alerts the user to log in using standard clinic staff credentials.
- **First-Time Google Onboarding:** If the Google account does not have clinic demographic records (mobile, DOB, address), the user is seamlessly routed to `google_onboarding.php` to complete required clinic profile details before entering their dashboard.

### C. Google Cloud Setup Guide
To enable live Google Sign-In:
1. Go to the [Google Cloud Console](https://console.cloud.google.com/).
2. Create or select a project.
3. Navigate to **APIs & Services > OAuth consent screen**:
   - User Type: **External**
   - Fill in App Name (e.g. *BrightSmile Dental Clinic*) and developer contact email.
   - Add scopes: `openid`, `.../auth/userinfo.email`, `.../auth/userinfo.profile`.
   - In Development / Testing mode, add your test Google account under **Test Users**.
4. Navigate to **APIs & Services > Credentials**:
   - Click **Create Credentials > OAuth client ID**.
   - Application type: **Web application**.
   - **Authorized JavaScript origins**:
     - `http://localhost`
     - `http://localhost:8888` (if using MAMP Mac default port)
   - **Authorized redirect URIs**:
     - `http://localhost/dental_clinic/frontend/login/google_callback.php`
     - `http://localhost:8888/dental_clinic/frontend/login/google_callback.php`
5. Copy your **Client ID** and **Client Secret**.
6. Create a `.env` file in the project root: `c:/MAMP/htdocs/dental_clinic/.env` (refer to `.env.example`):
   ```ini
   GOOGLE_CLIENT_ID=your-client-id-here.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=GOCSPX-your-secret-here
   GOOGLE_REDIRECT_URI=http://localhost/dental_clinic/frontend/login/google_callback.php
   ```
7. *Fallback Screen:* If credentials are not yet configured, clicking "Continue with Google" displays an informative setup screen with exact instructions rather than throwing an unhandled exception or faking authentication.

---

## 5. Role-Based Access Control & Multi-Role Integration

The system enforces strict multi-role segregation sharing a single database (`dental_clinic_db`):
- **Admin**: Full clinic administration, user account management (including Patient role assignment), clinic settings, audit logs, patient & appointment oversight, and unified billing reports.
- **Dentist**: Clinical findings, FDI Odontogram charts, diagnoses, treatment records, and assigned consultations. Can view billing status without editing financial transactions.
- **Receptionist**: Front desk operations, patient intake with duplicate detection, appointment scheduling & calendar triage, patient check-in with elapsed wait timers, and walk-in management. Newly registered online patients appear with "Portal User" tags.
- **Cashier**: Patient billing search, recording full and partial payments across multiple channels, automatic balance calculation, sequence-numbered Official Receipts with reprint auditing, and transaction reversals.
- **Patient**: Dedicated self-service portal. View upcoming and past appointments, book new consultations with real-time schedule conflict prevention, inspect personal treatment history and prescriptions, review bills and official receipts, and manage personal demographic profiles. Strict server-side guards block access to staff dashboards or other patients' data.

---

## 6. Patient Role Module & Automated Reminders

### A. Appointment Requests & Conflict Prevention (`request.php`)
- Registered patients select a specialist and date to query `dentist_schedules` and `appointments` in real time.
- Unavailable or conflicting time slots are detected server-side and client-side, preventing double-booking.
- Submissions create an appointment in **Pending** status with reference `APT-YYYY-XXXX`.
- Immediately generates a `REQUEST_SUBMITTED` in-app notification for the patient.

### B. Approved Visit Details & Cancellation (`appointments.php`)
- Separates pending requests from approved appointments via filter tabs (`All`, `Approved & Upcoming`, `Pending Requests`, `Past & History`).
- Interactive modal displays: Reference code, Doctor, Service, Scheduled Date & Time, Request Date, Approval Date, Reviewing Staff, Clinic Location/Contact, and Instructions.
- Online cancellation is supported for pending and approved appointments prior to the consultation, invalidating active reminders and sending cancellation notices.

### C. Notification & Reminder Engine (`notifications.php`)
- **Supported Events:** Request Submitted, Appointment Approved, Appointment Rejected, Rescheduled, Cancelled, and Upcoming Reminders.
- **Reminder Intervals:**
  - **24 Hours Before Visit** (`24_hours`)
  - **2 Hours Before Visit** (`2_hours`)
- **Reliability Safeguards:**
  - Stored in `appointment_reminders` with unique composite keys (`appt_{id}_24h`, `appt_{id}_2h`) to prevent duplicate reminders.
  - Automatically verified against appointment status before dispatch (cancelled/rejected visits do not receive reminders).
  - Evaluated on dashboard load via `process_due_reminders()` or background cron job.
- **In-App Notification Center:** Unread count badges on the header bell and sidebar, mark single as read, mark all as read, and reminder delivery log tracking.


