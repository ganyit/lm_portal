# LM School Expenses & Fee Management Portal (2026–2027)

A lightweight Core PHP 8+ & MySQL web application modeled directly on the **LM-Expenses-26-27** Google Spreadsheet.

## Features
- **Executive Dashboard (`index.php`)**: KPI cards (`Total Students Fee`, `Fee Collected`, `Franchisee Fee`, `Income to School`, `Expenses Till Date`, `Net Balance`), plus interactive Chart.js visualizations for monthly expenses and top spending categories.
- **Monthly Expense Matrix (`expenses.php`)**: Full `Apr-26` to `Mar-27` grid across all 18 expense categories (`Rent`, `Teachers Salary`, `Grocery`, `Stationery`, `EB`, etc.) with inline editing and automatic rollup totals.
- **Teacher Payroll (`salaries.php`)**: Monthly salary matrix for all 40 staff members (`Apr-26` to `Mar-27`). Updating salaries automatically syncs the monthly total into the `Teachers Salary` row in the main Expenses matrix.
- **Student Fee Tracker (`fees.php`)**: Class-wise filter (`DR`, `EW-A`, etc.), Agreed Fee, Term 1–3 payments, Franchisee Fee deduction, auto-calculated Balance, and quick payment entry.
- **Misc Budgets & Reference Rates (`misc.php`)**: Tracks recurring monthly/yearly reference rates (`Rent`, `Annexure Rent`, `EB`) and planned annual budgets (`Annual Day`, `Sports Day`, `STEM Lab`, etc.).
- **CSV Importer (`import_csv.php`)**: Upload `.csv` exports directly from your Google Sheet tabs (`Expenses`, `Teachers Salary`, `Student-Fee`) to bulk-load existing records into MySQL.

## Local Setup (XAMPP / WAMP / Laragon / LAMP)
1. Extract this folder into your web root (e.g. `C:\xampp\htdocs\lm_expenses_portal`).
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) and create a database named `lm_school_26_27`.
3. Import `schema.sql` into `lm_school_26_27` — this creates all tables and pre-populates your exact 2026–27 expense categories, monthly figures through Dec-26, 40 staff members, sample student records, and misc budgets.
4. Edit `config/db.php` if your MySQL username/password differs from `root` / `""`.
5. Visit `http://localhost/lm_expenses_portal/` in your browser.
