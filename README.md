# Budget-Pilot
A pilot application for tracking and managing financial budgets.


## Local database setup (XAMPP / MariaDB)

Start MySQL in XAMPP. In phpMyAdmin use **Import** for each file in order.

1. Import [database/schema.sql](database/schema.sql) to create `budget_pilot_db`, its tables, six views and default categories. Skip the old `seed_categories.sql`, which targets the previous schema.
2. **Optional, local development only.** Import [database/seed_test_data.sql](database/seed_test_data.sql) after the schema. It includes fictional accounts, household finances, illustrative LKR prices and supplier data. Never load these shared credentials into a live database.

**Existing databases** need separate migrations. Back up your database first. Reimporting the fresh schema will not update existing table definitions or backfill household data. [database/email_otp_upgrade.sql](database/email_otp_upgrade.sql) covers only the email verification upgrade.

## OTP email setup

1. If `config/mail.php` is missing, copy `config/mail.example.php` to `config/mail.php`. The local file is ignored by Git.
2. In the local file, set `username` to your Gmail address and `password` to a 16-character Gmail App Password with spaces removed. Keep credentials out of the example file.
3. Request an email verification or password reset code. PHP needs OpenSSL, a trusted CA store and outbound access to Gmail SMTP over implicit TLS on port 465. Check the PHP error log for the failed SMTP stage and reply code if delivery fails.

Codes expire after five minutes. Only the latest code works. Resends require a 60-second wait following an accepted send.

## Suggest Plan

Enter income and fixed expenses first. The Budgets page then divides the money left between the variable categories, using typical spending in all Sri Lanka (NCPI) or Colombo (CCPI). What is left after the variable expenses becomes the suggested savings, which the head can change. Nothing is stored until Save Budget. The percentages are in the `budget_plan_percentages` table, with their source in [database/schema.sql](database/schema.sql). If your database is older, import `schema.sql` again to add the table, the new category and the latest percentages. Existing records are kept.

## Household roles

| Role | Can do |
| --- | --- |
| Head | Created the household. Everything, including budgets, incomes, loans and people |
| Member | Add expenses, pay rent and tuition, use the cart and shared shopping lists |

New customers start without a household. On the Household page they create one, or join one: the head adds them by email, they get the household code in their notifications and enter it. A customer can be in one household only.

If your database is older, import `schema.sql` again. It adds the `household_invites` table, turns viewers into members and keeps existing records.

All demo accounts use the password `PilotDemo!42`. Use the matching portal.

| Portal | Active test email | Scenario |
| --- | --- | --- |
| Admin | dilani@example.test | Supplier approvals and product moderation |
| Customer | nimal@example.test | Household head, budgets and expenses |
| Customer | kavindi@example.test | Household member |
| Supplier | chamara@example.test | Rice products and promotion |
| Supplier | malini@example.test | Pending curd listing |

The seed skips existing records on repeat imports. Monthly income, budgets and expenses use the database server's current month. Running it in a later month adds that month's fixtures. For status checks, try kamal@example.test (pending supplier), ruwan@example.test (suspended supplier) or kumaran@example.test (locked customer).
