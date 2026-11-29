<?php
// ============================================================
// changelog.php
// Version history and feature log.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
requireLogin();

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title">📋 What's New</h1>

<div class="changelog">

    <div class="cl-version">
        <div class="cl-version-header">
            <span class="cl-badge">v2.9</span>
            <span class="cl-version-title">Welcome Links &amp; Production Launch</span>
            <span class="cl-version-date">November 2026</span>
        </div>
        <ul class="cl-items">
            <li>
                <strong>Welcome Links in Message Center</strong> — Messages that include <code>{PASSWORD_RESET_LINK}</code> now send every recipient their own one-time link. Choose the link type ("Welcome — set your password" or "Password reset") and how long it stays valid (2 hours to 14 days; 7 days by default). The preview shows where the link will appear.
            </li>
            <li>
                <strong>New Placeholder: {LINK_EXPIRY}</strong> — Shows how long the link is valid, e.g. "7 days".
            </li>
            <li>
                <strong>Set Password &amp; Sign In</strong> — Welcome links open a personal "Welcome, Name!" page. After choosing a password you're signed straight in to the home page.
            </li>
            <li>
                <strong>Safer Password Links</strong> — Each link works only once, a new link replaces any older unused one, and links are stored in a scrambled form so they can't be read from the database.
            </li>
            <li>
                <strong>Emails Stay Light in Dark Mode</strong> — Apple Mail no longer darkens the email colors, and dates like "November 28" are no longer turned into calendar links.
            </li>
            <li>
                <strong>Home Page Greeting</strong> — New "Merry Christmas and Happy Holidays" welcome with a refreshed subtitle, and your match now reads "Shhh… you're <em>Name</em>'s Secret Santa this year!"
            </li>
            <li>
                <strong>Kids' Christmas Lists</strong> — Corrected the name everywhere (menu, home page, list page). Each kid's list now has a "← Kids' Christmas Lists" link back to the overview.
            </li>
            <li>
                <strong>Editable Wish List Access</strong> — When assigning a gifter to a kid's list, an Editable checkbox controls whether that gifter can add and edit gifts on the list. Without it, the gifter sees the list but can't change the items.
            </li>
            <li>
                <strong>Admin Menu</strong> — Admin pages are grouped under an Admin dropdown, separated from the regular menu by a gold divider. Backup is now in the menu too.
            </li>
            <li>
                <strong>Matching Theme Everywhere</strong> — The login, password, profile, backup, changelog, and all admin pages now use the site's red, gold, and cream colors and fonts.
            </li>
            <li>
                <strong>Clearer Sign-In Links</strong> — On the forgot and reset password pages, "Request a new reset link" and "Back to Sign In" are now clearly separate links.
            </li>
            <li>
                <strong>Longer Warning Messages</strong> — Warning alerts now stay on screen for 15 seconds before fading.
            </li>
            <li>
                <strong>Production Launch</strong> — The site now runs at <strong>secretsanta.nelsonone.com</strong>, with its own database and settings separate from the test site, and private server files locked down.
            </li>
        </ul>
    </div>

    <div class="cl-version cl-version-older">
        <div class="cl-version-header">
            <span class="cl-badge cl-badge-old">v2.8</span>
            <span class="cl-version-title">UI Refinements &amp; Email Polish</span>
            <span class="cl-version-date">June 2026</span>
        </div>
        <ul class="cl-items">
            <li>
                <strong>Email Footer Gold Trim</strong> — The email footer now has a 4px gold border at the top, matching the gold trim on the site footer and email header container.
            </li>
            <li>
                <strong>Email Footer Color</strong> — The email footer background was updated to match the site's dark red footer color for visual consistency.
            </li>
            <li>
                <strong>Wider Wishlist Email</strong> — The kids' Christmas list email is now 15% wider (690px) for easier reading.
            </li>
            <li>
                <strong>Wishlist Email: Left-Justified Gifts</strong> — Gift cells in the Christmas list email are now left-aligned instead of centered.
            </li>
            <li>
                <strong>Wishlist Email: Row Separators</strong> — Added a subtle divider line between each gift row in the Christmas list email.
            </li>
            <li>
                <strong>Wishlist Email: Purchased Column Centered</strong> — The Purchased column header and Yes/No values are now centered in the email table.
            </li>
            <li>
                <strong>Site Footer Gold Trim</strong> — The site footer now has a matching 4px gold border at the top, consistent with the email design.
            </li>
            <li>
                <strong>No Empty Dashes</strong> — Removed em-dash placeholders from empty Description and Link fields across My Wish List, Giftee's Wish List, and Kids' Christmas List pages. Empty fields now show nothing.
            </li>
            <li>
                <strong>Kids' List: Removed "Still Needed" Count</strong> — The "X still needed" label has been removed from the kids' Christmas list cards. The "All purchased ✓" indicator still appears when complete.
            </li>
            <li>
                <strong>Mobile Nav: Menu Below Brand</strong> — On mobile, the hamburger menu now always expands below the Secret Santa brand row rather than appearing to the side.
            </li>
            <li>
                <strong>Mobile Messages: Send Button Repositioned</strong> — On the mobile Messages page, the Send button now appears inline next to the message subject instead of below the role badges.
            </li>
            <li>
                <strong>Home Page: Hero Banner Removed</strong> — The red budget banner has been removed from the home page for a cleaner layout.
            </li>
        </ul>
    </div>

    <div class="cl-version cl-version-older">
        <div class="cl-version-header">
            <span class="cl-badge cl-badge-old">v2.7</span>
            <span class="cl-version-title">Database Cleanup &amp; Message Center Upgrades</span>
            <span class="cl-version-date">June 2026</span>
        </div>
        <ul class="cl-items">
            <li>
                <strong>Stable String IDs</strong> — Roles, message templates, and config keys now use their natural string identifiers as primary keys (e.g. <code>secret_santa</code>, <code>password_reset</code>, <code>XMAS_YEAR</code>) instead of auto-increment integers. This makes the database consistent across environments and eliminates sync issues between dev and production.
            </li>
            <li>
                <strong>Message Template IDs</strong> — Each message template now has a permanent string ID (e.g. <code>ss_welcome_message</code>). When creating a new template, the ID is auto-suggested from the template name and can be customized before saving. The ID is shown read-only on the edit form and cannot be changed after creation.
            </li>
            <li>
                <strong>Database Backup</strong> — A new Backup page under Admin tools generates a full SQL dump of all app tables, downloadable as a timestamped <code>.sql</code> file. Useful before running migrations or making bulk changes.
            </li>
            <li>
                <strong>Send Loading Overlay</strong> — Clicking Send Message now shows a spinner overlay while the message is being delivered. The send button is disabled and the page shows a status message — especially helpful when sending to a large group.
            </li>
            <li>
                <strong>Faster Bulk Sends</strong> — Bulk email sending now reuses a single SMTP connection across all recipients instead of reconnecting for each one, significantly reducing send time for large lists.
            </li>
            <li>
                <strong>Message Center: Send Panel Improvements</strong> — The send panel now shows the template name in the heading and includes a toggleable list of all eligible users for that message. Click to expand or collapse.
            </li>
            <li>
                <strong>Message Center: Search &amp; Role Filter</strong> — The template list now has a live search box and a role filter dropdown. Filter by text, by role, or both at once.
            </li>
            <li>
                <strong>Message Center: Send Log Link</strong> — "Show Send Log" has been changed from a button to a plain hyperlink for a cleaner look.
            </li>
        </ul>
    </div>

    <div class="cl-version cl-version-older">
        <div class="cl-version-header">
            <span class="cl-badge cl-badge-old">v2.6.1</span>
            <span class="cl-version-title">UI Polish &amp; User Report</span>
            <span class="cl-version-date">June 2026</span>
        </div>
        <ul class="cl-items">
            <li>
                <strong>User Report</strong> — A new User Report view in User Management lists every user with their first name, last name, email, phone, status, roles, and wishlist access assignments in one place. Return to List link at top and bottom.
            </li>
            <li>
                <strong>Cleaner User List</strong> — The Roles column has been removed from the main user list to reduce clutter. Role filtering still works via the dropdown. Full role details are available in the User Report.
            </li>
            <li>
                <strong>Internal System Use Flag</strong> — Message templates can now be marked as Internal System Use. When set, the Send button is hidden everywhere so system-only messages like Password Reset can't be triggered manually.
            </li>
            <li>
                <strong>Message Center Navigation</strong> — Added a "← Return to List" back-link above the edit form, matching the style used on the Wishlists page. The Send button has been simplified to "Send Message."
            </li>
            <li>
                <strong>Initialize New Season</strong> — The button label on the Config page has been cleaned up from "Show Initialize New Season" to just "Initialize New Season."
            </li>
        </ul>
    </div>

    <div class="cl-version cl-version-older">
        <div class="cl-version-header">
            <span class="cl-badge cl-badge-old">v2.6</span>

            <span class="cl-version-title">Polished Messaging &amp; Admin Tools</span>
            <span class="cl-version-date">June 2026</span>
        </div>
        <ul class="cl-items">
            <li>
                <strong>HTML Email Branding</strong> — All outbound messages now use a styled HTML email template with a red header, clean body, and branded footer — matching the look of the wishlist email.
            </li>
            <li>
                <strong>Password Reset Email</strong> — The password reset email now uses the same HTML template, with a properly formatted clickable reset link. Fixed an encoding issue that caused garbled subject lines.
            </li>
            <li>
                <strong>Message Center Overhaul</strong> — Editing a message now hides the template list and log toggle to reduce clutter. The Send Message panel is hidden by default and revealed with a dedicated button. The edit form stays open after saving so you can keep making changes.
            </li>
            <li>
                <strong>Eligible Roles Grid</strong> — The Allowed Roles section on message templates now uses the same dynamic role grid as User Management — add roles from a dropdown with descriptions, remove with ×. Renamed to "Eligible Roles" throughout. The internal <em>all_roles</em> role is excluded.
            </li>
            <li>
                <strong>Smarter Send Panel</strong> — Send To is now a dropdown: choose "All eligible users" or "Select individuals." Individual mode shows only users with the message's eligible roles. Duplicate sends are prevented regardless of how many roles a user has.
            </li>
            <li>
                <strong>Send Log Improvements</strong> — The log is now hidden by default with a show/hide toggle. All log entries are fetched (no more 25-row cap) with 25-per-page pagination and a live search. A Secret Santa Year column now tracks which year each message was sent for.
            </li>
            <li>
                <strong>Quick Send from List</strong> — A 📤 Send button in the template list takes you directly to the Send panel. The Return button is context-aware — it goes back to the list or back to the edit form depending on how you got there.
            </li>
            <li>
                <strong>Internal System Use Flag</strong> — Message templates can now be marked as Internal System Use. When set, the Send button is hidden everywhere — useful for templates like Password Reset that are sent automatically by the system and should never be triggered manually.
            </li>
            <li>
                <strong>Config Admin Sorting &amp; Pagination</strong> — The config table now supports click-to-sort on Key and Value columns, with 10-per-page pagination, Prev/Next, and a View All option. Search interacts with sort and pagination.
            </li>
            <li>
                <strong>Error Alert Timing</strong> — Error alerts now stay visible for 30 seconds instead of 4, giving you time to read them before they fade.
            </li>
            <li>
                <strong>Session Fixes</strong> — Fixed PHP session warnings on the Forgot Password and Reset Password pages that appeared when a session was already active.
            </li>
        </ul>
    </div>

    <div class="cl-version cl-version-older">
        <div class="cl-version-header">
            <span class="cl-badge cl-badge-old">v2.5</span>
            <span class="cl-version-title">Roles &amp; Wishlists</span>
            <span class="cl-version-date">2026</span>
        </div>
        <ul class="cl-items">
            <li>
                <strong>User Roles</strong> — Users can now have one or more roles: Admin, Secret Santa, Wishlist Only, and Wishlist Gifter. Each role controls what a person can see and do in the app.
            </li>
            <li>
                <strong>Wishlist Only</strong> — A new role for kids and younger family members. They can log in and build their own wish list without being included in the Secret Santa exchange. Their menu is simplified to just what they need.
            </li>
            <li>
                <strong>Wishlist Gifter</strong> — A new role for parents and grandparents. Gifters can view the wish lists of the Wishlist Only users assigned to them, mark items as purchased, add items to the list, and email the list to themselves.
            </li>
            <li>
                <strong>Purchase Tracking</strong> — Wishlist Gifters can mark items as purchased. The item shows who claimed it so gifters can coordinate. The Wishlist Only user never sees this information.
            </li>
            <li>
                <strong>Wishlist Access Management</strong> — Admins can control exactly which Wishlist Only users each Gifter has access to, right from the User Management page.
            </li>
            <li>
                <strong>Role-Based Messaging</strong> — Messages now have Allowed Roles, so a message can be restricted to specific roles. When sending, you can target by role, by individual users, or both. A user with multiple roles only receives the message once.
            </li>
            <li>
                <strong>Personalized Home Page</strong> — The home page now shows different content and a different greeting message depending on your role. The greeting messages are configurable by an admin in the Config page.
            </li>
            <li>
                <strong>New Dev URL</strong> — The dev site is now available at its own clean address instead of a subfolder path.
            </li>
            <li>
                <strong>Version Footer</strong> — The version number now appears in the footer of every page and links to this changelog.
            </li>
        </ul>
    </div>

    <div class="cl-version cl-version-older">
        <div class="cl-version-header">
            <span class="cl-badge cl-badge-old">v2.0</span>
            <span class="cl-version-title">Full Rebuild</span>
            <span class="cl-version-date">2025</span>
        </div>
        <ul class="cl-items">
            <li>Complete rewrite of the app from scratch with a cleaner design and better structure.</li>
            <li>User accounts with login, remember me, and password reset by email.</li>
            <li>Personal wish lists — add, edit, and delete gift ideas for your Secret Santa to browse.</li>
            <li>Secret Santa matching — the admin generates the matches and reveals them when ready.</li>
            <li>View your giftee's wish list once matches are announced.</li>
            <li>Admin tools: user management, match generation, message center, and app configuration.</li>
            <li>Message templates with placeholders, send by email or SMS, and a send log.</li>
            <li>Pronoun-aware copy throughout — set your pronoun preference in your profile.</li>
            <li>Secrets managed securely via a self-hosted Infisical vault — no passwords in config files.</li>
        </ul>
    </div>

</div>

<style>
.changelog { max-width: 780px; }

.cl-version {
    background: var(--card);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 1.5rem 1.75rem;
    margin-bottom: 1.25rem;
    border-left: 5px solid var(--red);
}
.cl-version-older { border-left-color: var(--border); }

.cl-version-header {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 1.1rem;
    flex-wrap: wrap;
}

.cl-badge {
    background: var(--red);
    color: #fff;
    font-size: 0.85rem;
    font-weight: 700;
    padding: 0.25rem 0.7rem;
    border-radius: 20px;
    white-space: nowrap;
}
.cl-badge-old {
    background: var(--muted);
}

.cl-version-title {
    font-family: 'Playfair Display', serif;
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--text);
}

.cl-version-date {
    font-size: 0.88rem;
    color: var(--muted);
    margin-left: auto;
}

.cl-items {
    list-style: none;
    padding: 0;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
}

.cl-items li {
    font-size: 0.95rem;
    color: var(--text-mid);
    line-height: 1.55;
    padding-left: 1.25rem;
    position: relative;
}

.cl-items li::before {
    content: '✓';
    position: absolute;
    left: 0;
    color: var(--red);
    font-weight: 700;
}

.cl-version-older .cl-items li::before {
    color: var(--muted);
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
