# SWL Consistency Audit: Full Tutorial & User Guide

Welcome to the **SWL Consistency Audit** plugin! This guide will walk you through the complete setup to build a dynamic, personalized report system for your users.

---

## 📋 Prerequisites
Before you begin, ensure the following are installed and active:
1.  **Forminator** (Mandatory): This plugin is used for all data capture and powers the condition builder.
2.  **Kit (ConvertKit)** (Optional): If you wish to sync reports to your CRM.

---

## 🚀 Step-by-Step Setup

### Step 1: Select Your Trigger Form
The plugin needs to know which form submission should trigger a report.
1.  Navigate to **Consistency Audit > Settings**.
2.  In the **General Settings** tab, look for **Trigger Form**.
3.  Select your desired Forminator form from the dropdown.
4.  Click **Save Changes**.
    > [!IMPORTANT]
    > You must select a form first, as this enables the field variables in the next steps.

### Step 2: Create Your Content Blocks
Content Blocks are the "puzzle pieces" of your report.
1.  Go to **Content Blocks > Add New**.
2.  **Using Fields**: On the right sidebar, you will see a box called **Available Field Variables**. These are pulled directly from your selected Trigger Form.
3.  **Click to Copy**: Click any variable (like `{{name-1}}`) to copy it, then paste it into your editor. These will be replaced with real user data when the report is generated.
4.  **Save Your Blocks**: Create as many blocks as you need for your report (Intro, Conclusion, Tips, etc.).

### Step 3: Build Your Report Layout
Now, arrange your blocks in the order you want them to appear in the report.
1.  Go to **Consistency Audit > Settings > Report Layout**.
2.  **Adding Blocks**:
    *   **Drag and Drop**: Drag blocks from the "Available Blocks" column on the right into the "Active Report Blocks" list on the left.
    *   **Bulk Add**: Use the checkboxes in the "Available Blocks" list and click **Add to Layout** to move multiple items at once (just like WordPress menus!).
3.  **Reordering**: Drag items up and down in the "Active" list to change their position in the final report.

### Step 4: Add Conditional Logic
You can show or hide specific blocks based on how the user answered the form.
1.  On any block in the **Active Report Blocks** list, click the **Gear Icon** (⚙️).
2.  **Add Rules**: Click "Add Rule" to define a condition (e.g., `If [radio-1] [Equals] [Rarely]`).
3.  **Handling Long Lists**: The condition popup has a built-in scroll bar, so you can add dozens of rules without losing track.
4.  **AND/OR Logic**: 
    *   Set the **Match** type to **All (AND)** if the user must meet every rule.
    *   Set it to **Any (OR)** if meeting just one rule should show the block.
5.  **Apply**: Click "Apply Conditions" and then **Save Report Layout**.

### Step 5: Configure Delivery
Decide how the users will receive their reports.
1.  **Direct Email**: Enable this in **General Settings** to send the report instantly from your WordPress site.
2.  **Kit Sync**: Enter your API Key/Secret to sync the full report content into a custom field in your Kit account.
3.  **Activity Logs**: Check the **Activity Logs** tab to see a real-time history of every email sent and any secret kit syncs.

### Step 6: Review & Manual Edits
Sometimes you might want to tweak a report before it goes out.
1.  Go to **Audit Reports**. Every form submission creates a draft report here.
2.  **Edit**: You can manually edit the assembled HTML if needed.
3.  **Regenerate**: If you've updated your Content Blocks and want to refresh an existing report with the latest text, click **Regenerate Report Content** in the sidebar. This will overwrite manual edits with the latest block data.
4.  **Test**: Use the **Email Actions** sidebar inside a report to send a test copy to yourself before approving it for the user.

---

## 💡 Pro Tips
*   **Is Empty / Is Not Empty**: Use these operators in the logic builder to show blocks only if a user skipped or filled out an optional question.
*   **Special Blocks**: The "Behavioral Barriers" and "Stories Section" are dynamic. They pick specific content blocks automatically based on the score!

---
Developed by **Muhammad Usama Shaheen** Powered By **FlyWebSolutions**
