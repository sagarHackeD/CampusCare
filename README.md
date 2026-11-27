# CampusCare complaint tracker

A simple PHP and MySQL college project for submitting campus complaints, tracking official updates, and reviewing resolved work.

## Run with XAMPP

1. Copy this folder into XAMPP's `htdocs` directory.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, choose **Import**, and import `database.sql`.
4. If your MySQL username or password is not the XAMPP default, update the connection values in `config.php`.
5. Open `http://localhost/complait%20system/register.php` and create a normal user account.
6. To make an account an official, run this in phpMyAdmin's SQL tab, replacing the email:

   ```sql
   UPDATE users SET role = 'official' WHERE email = 'official@example.com';
   ```

7. Sign out and sign back in with that account. Officials will be taken to the officials' portal; users go to their complaint page.

## Main files

- `database.sql` creates the database and tables.
- `config.php` contains the MySQL connection settings.
- `register.php`, `login.php`, and `logout.php` handle accounts.
- `index.php` is the user complaint and tracking page.
- `official.php` is the officials' dashboard.
- `functions.php` has shared helpers, including photo upload handling.
- `style.css` contains the page styling.

Users can enter a location manually and may also allow the browser to attach GPS coordinates. GPS permission requires HTTPS when the app is deployed; it works on `localhost` during development. Complaint photos and official update photos are optional and limited to JPG, PNG, or WebP files up to 5 MB.

## Requirements

- PHP with the PDO MySQL extension enabled
- MySQL or MariaDB
- Apache (included with XAMPP)
