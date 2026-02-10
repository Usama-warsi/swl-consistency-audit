# SWL Consistency Audit

Core logic for the **Sustainable Weight Loss (SWL) Consistency Audit** system. This plugin manages the assembly of personalized audit reports based on user submissions and integrates with Kit (ConvertKit) for delivery.

## 🚀 Overview

The SWL Consistency Audit plugin captures user data from Forminator forms, processes it through a custom scoring engine to identify "Behavioural Barriers" and "Story Traps," and generates a comprehensive report. This report is then saved as a custom post type (`audit_report`) and delivered to the user via direct email or synchronized to their Kit profile.

## ✨ Key Features

-   **Automated Report Assembly**: Dynamically builds reports using pre-defined content blocks (X and S blocks) based on user responses.
-   **Forminator Integration**: Automatically triggers report generation upon form submission.
-   **Dual Delivery System**:
    -   **Direct Email**: Reliable HTML email delivery from WordPress using `wp_mail()`.
    -   **Kit (ConvertKit) Sync**: Syncs report content to a custom field in Kit for use in email sequences and automations.
-   **Editorial Layer**: Allows admins to review and manually edit reports before sending.
-   **Import/Export Tools**: Easily migrate content blocks between environments using JSON.
-   **Activity Logs**: Track the status of every email and sync attempt.

## 🛠 Technical Architecture

### Audit Engine
The core logic resides in `includes/audit-engine.php`. It handles:
-   **Scoring Logic**: Monitors specific field values to trigger "X Blocks" (Behavioural Barriers) and "S Blocks" (Story Traps).
-   **Report Content**: Blocks are retrieved from the `content_block` custom post type based on slugs (e.g., `report-intro`, `x-feedback-loops`, `s1`).
-   **Custom Post Types**:
    -   `audit_report`: Stores the final generated report and user metadata.
    -   `content_block`: Stores the reusable text fragments for the report.

### Integrations
-   **Forminator**: Hooks into `forminator_custom_form_submit_before_set_fields` to capture submission data.
-   **Kit API**: Uses ConvertKit API V3 to search for/update subscribers and apply tags.

## ⚙️ Configuration

### 1. General Settings
Navigate to **Consistency Audit > General Settings** to configure:
-   **Kit API Credentials**: API Key and Secret.
-   **Field Mapping**: Map the report content to a Kit custom field slug.
-   **Direct Email**: Enable/disable direct WordPress email and set sender details.

### 2. Import Content Blocks
Go to the **Tools** tab to import the initial content blocks JSON. Overwrite options are available for updates.

### 3. Monitoring
Check the **Activity Logs** tab to ensure reports are being delivered successfully.

## 📝 Requirements

-   WordPress 5.0+
-   PHP 7.4+
-   **Forminator** (for frontend data capture)
-   **Kit (ConvertKit)** account (optional, for CRM sync)

---
Developed by **Muhammad Usama Shaheen** Powered By **FlyWebSolutions**
