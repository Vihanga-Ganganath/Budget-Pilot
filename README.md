# Budget-Pilot
A pilot application for tracking and managing financial budgets.


## Local database setup (XAMPP / MariaDB)

Start MySQL in XAMPP. In phpMyAdmin use **Import** for each file in order.

1. Import [database/schema.sql](database/schema.sql) to create `budget_pilot_db`, the tables, six views and required lookup categories. This creates no users or sample products.
2. **Optional, local development only.** Import [database/seed_test_data.sql](database/seed_test_data.sql) into the fresh installation. It includes fictional accounts, household finances, illustrative LKR prices and supplier data. Never load these shared credentials into a live database.

**Upgrading an existing database:** back it up, then import [database/schema.sql](database/schema.sql) again before opening the app. It adds household codes, the viewer role and the household on each income record. Existing records are kept.

## Household roles

| Role | Can do |
| --- | --- |
| Head | Everything, including budgets, incomes, loans and people |
| Member | Add expenses, pay rent and tuition, use the cart |
| Viewer | Look only |

A customer without a household is asked to create one, or join one with the code on the head's Household page.

All demo accounts use the password `PilotDemo!42`. Use the matching portal.

| Portal | Active test email | Scenario |
| --- | --- | --- |
| Admin | dilani@example.test | Supplier approvals and product moderation |
| Customer | nimal@example.test | Household head, budgets and expenses |
| Customer | kavindi@example.test | Household member |
| Supplier | chamara@example.test | Rice products and promotion |
| Supplier | malini@example.test | Pending curd listing |

The seed skips existing records on repeat imports. Monthly income, budgets and expenses use the database server's current month. Running it in a later month adds that month's fixtures. For status checks, try kamal@example.test (pending supplier), ruwan@example.test (suspended supplier) or kumaran@example.test (locked customer).
