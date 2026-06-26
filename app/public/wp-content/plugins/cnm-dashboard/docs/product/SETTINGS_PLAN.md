# Settings Module Product Plan

This document serves as the UX and product blueprint for the **Settings & Configurations** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: Configure profile details, toggle notification channels, and manage subscriptions/billing tiers.
* **Target User**: Both Students (profile settings) and Parents (profile + billing configurations).
* **Required Permissions**: `cnm_view_student_dashboard` or `cnm_view_parent_dashboard` capabilities.

---

## 2. Layout & Wireframe Grid
The interface uses a tabbed layout:
* **Section A (Settings Tabs Menu)**: Horizontal navigation containing:
  * **Profile settings** (All roles).
  * **Notifications** (All roles).
  * **Billing & Links** (Parent role only).
* **Section B (Settings Form Container)**: A glassmorphic card loading the active form:
  * **Profile Form**: Input fields for Full Name, Email, timezone, and Password reset.
  * **Notifications Panel**: Checkboxes toggling alerts for daily streaks, report deliveries, and system announcements across Web, Email, and SMS.
  * **Billing Panel (Parent only)**: Stripe subscription details, past payment histories, and a customer portal redirect button.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "Settings" as active.
* **Primary Actions**:
  * **Save Changes Button**: Primary Indigo button. Sends updated form values to the database.
  * **Cancel Button**: Resets form values to their previous states.
  * **Manage Subscription Link (Parent only)**: Redirects to Stripe portal.

---

## 4. UI States

### Form Validation States
* **Focal Shadow Ring**: Input outlines glow Electric Indigo on focus.
* **Error Text**: If email formatting is invalid or required fields are blank:
  * *Visual:* Soft red border with error message text beneath inputs.
  * *Text:* "Please enter a valid email address."

### Loading States
* **Skeleton Form Skeletons**: Muted grey lines representing tabs, form label headers, and input boxes.

### Error States
* **Save Failure Alert**: If database update fails:
  * *Text:* "Failed to save configuration. Please try again."

---

## 5. Future Integrations
* **Stripe Billing Customer Portal API**: Safe webhook updates to handle card updates, subscription cancels, or tier modifications.
* **TFA Authentication**: Connect Google Authenticator for enhanced parent security.
