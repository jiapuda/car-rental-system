# Car Rental System

## Project Description

The Car Rental System is a web-based application developed
for the Event-Driven Programming subject. It is designed to
simplify vehicle reservations, payment verification, rental
management, and customer transactions.

The system provides separate interfaces for administrators,
cashiers, and customers. It uses event-driven programming
to handle user actions, payment updates, email notifications,
and other system activities.

## System Users

### Administrator

- Manage vehicles and vehicle photos.
- Manage registered user accounts.
- Monitor customer reservations.
- Confirm vehicle pickup and return.
- Generate reports and view payment receipts.
- Monitor system activity logs.

### Cashier

- View customer payment requests.
- Verify and approve submitted payments.
- Reject invalid payment requests.
- View payment history and receipts.
- Receive payment notifications.

### Customer

- Register an account with email verification.
- Browse available vehicles.
- View vehicle photos from different angles.
- Filter vehicles according to preferences.
- Reserve vehicles for selected rental dates.
- Submit simulated payments.
- Monitor booking and payment status.
- View payment receipts.
- Receive notifications and rental reminders.

## System Features

- Role-based access control
- Email verification using OTP
- Secure account authentication
- Vehicle management
- Vehicle photo carousel
- Real-time vehicle availability checking
- Automatic rental fee calculation
- Reservation management
- Simulated GCash and Maya payments
- Payment verification
- Digital payment receipts
- Vehicle pickup and return management
- Email notifications
- In-system notification center
- Rental reminders
- Activity logging
- Administrative reports
- Login attempt protection
- Responsive user interface

## Rental and Payment Rules

- Customers must provide at least a 50% down payment
  to confirm their reservation after payment verification.
- Customers may also choose to pay the full rental amount.
- A verified 50% down payment is sufficient for vehicle
  pickup, subject to the rental schedule and availability.
- Only the administrator can confirm vehicle pickup
  and return.
- Vehicles must be returned even if the customer has
  an outstanding balance.
- Remaining balances can be settled after vehicle pickup
  or return.
- Customers receive reminders about outstanding payments.

## Event-Driven Programming

The system applies event-driven programming through
JavaScript events and a PHP EventBus.

Events are triggered by actions such as:

- User login and registration
- Vehicle reservation
- Rental date selection
- Vehicle availability checking
- Payment submission
- Payment approval and rejection
- Vehicle pickup and return
- Notification updates

These events allow different system components to respond
to user actions and system changes.

## Technologies Used

### Frontend

- HTML5
- CSS3
- JavaScript

### Backend

- PHP
- MySQL / MariaDB
- PHP Data Objects (PDO)

### Development Environment

- XAMPP
- Apache Web Server
- phpMyAdmin
- Visual Studio Code

### Libraries and Dependencies

- PHPMailer
- PHP PDO MySQL extension
- PHP OpenSSL extension
- PHP mbstring extension
- PHP fileinfo extension

PHPMailer is included in the project directory.
No separate Composer installation is required for the
included library.

## API Integration

The system includes internal HTTP API endpoints that
return JSON responses.

| API Endpoint | Purpose |
| --- | --- |
| booking_availability.php | Checks vehicle availability and calculates rental costs. |
| notifications_api.php | Retrieves notifications and updates their read status. |

JavaScript Fetch API is used to communicate with these
endpoints without requiring a full page reload.

The system also uses Gmail SMTP through PHPMailer
to deliver email verification codes and notifications.

## Database Design

Database Name: car_rental_system

The database contains the following tables:

| Table | Description |
| --- | --- |
| users | Stores registered user accounts. |
| cars | Stores vehicle information. |
| photos | Stores vehicle photo paths and angles. |
| bookings | Stores customer reservations. |
| payments | Stores verified payment transactions. |
| payment_requests | Stores submitted payment requests. |
| notifications | Stores system notifications. |
| rental_reminders | Stores rental reminder records. |
| activity_logs | Stores system activity records. |
| login_attempts | Stores failed login attempt information. |

The database uses relationships and foreign keys to
maintain data consistency.

## Installation Guide

### Requirements

- XAMPP
- PHP 8.2 or a compatible version
- MySQL or MariaDB
- Web browser
- Internet connection for email functionality

### Step 1: Download the Project

Download or clone this repository.

Extract the project folder into the XAMPP htdocs directory.

Example:

    C:\xampp\htdocs\car-rental-system

### Step 2: Start XAMPP

Open the XAMPP Control Panel and start:

- Apache
- MySQL

### Step 3: Set Up the Database

1. Open http://localhost/phpmyadmin/
2. Create a database named car_rental_system.
3. Select the database.
4. Open the Import tab.
5. Import the included car_rental_system.sql file.

The included SQL file contains the database structure
only to protect existing user and transaction information.

### Step 4: Configure the Database Connection

Open db.php and check the database connection settings.

Default local development settings:

    Host: 127.0.0.1
    Port: 3306
    Database: car_rental_system
    Username: root
    Password: empty

Modify these settings if your local database configuration
is different.

### Step 5: Configure Email

1. Locate mail_config.example.php.
2. Create a copy named mail_config.php.
3. Enter your Gmail address and Google App Password.
4. Check the SMTP configuration.

Default Gmail SMTP settings:

    Host: smtp.gmail.com
    Port: 465
    Encryption: SSL/TLS

Google two-step verification must be enabled to create
an App Password, subject to Google account eligibility.

Never upload mail_config.php or actual email credentials
to a public repository.

### Step 6: Create Administrator and Cashier Accounts

Administrator and cashier accounts are created directly
in the database.

To create a password hash, open Command Prompt and run:

    C:\xampp\php\php.exe -r "echo password_hash('YourChosenPassword', PASSWORD_DEFAULT);"

Copy the generated password hash.

Open the SQL tab of the car_rental_system database
in phpMyAdmin and execute:

```sql
INSERT INTO users
(first_name, last_name, name, email, password, role, active)
VALUES
(
    'System',
    'Administrator',
    'System Administrator',
    'admin@example.com',
    'PASTE_GENERATED_PASSWORD_HASH',
    'admin',
    1
);
```

To create a cashier account:

```sql
INSERT INTO users
(first_name, last_name, name, email, password, role, active)
VALUES
(
    'System',
    'Cashier',
    'System Cashier',
    'cashier@example.com',
    'PASTE_GENERATED_PASSWORD_HASH',
    'cashier',
    1
);
```

Replace the example email addresses and password hashes
with your own account information. Generate a separate
strong password for each account.

Customers can register through the system's
registration page.

### Step 7: Run the System

Open the following address in your browser:

    http://localhost/car-rental-system/

Log in using the account created during database setup.

Use the administrator interface to add vehicles and
upload vehicle photos before testing reservations.

## Project Structure

    car-rental-system/
    |
    |-- admin/
    |-- assets/
    |-- cashier/
    |-- customer/
    |-- includes/
    |-- PHPMailer/
    |-- uploads/
    |
    |-- .gitignore
    |-- .htaccess
    |-- booking.css
    |-- booking.js
    |-- booking_availability.php
    |-- car_modal.css
    |-- car_photos.css
    |-- car_rental_system.sql
    |-- dashboard.css
    |-- db.php
    |-- email_events.php
    |-- index.php
    |-- mail_config.example.php
    |-- mailer.php
    |-- notifications.css
    |-- notifications.js
    |-- notifications_api.php
    |-- receipt.css
    |-- reports.css
    |-- script.js
    |-- simulated_payments.php
    |-- style.css
    |-- README.md

## Security Features

- Password hashing and verification
- Role-based access control
- Session-based authentication
- Email OTP verification
- Prepared SQL statements
- CSRF protection
- Server-side input validation
- Direct file access restrictions
- Temporary account login cooldown
- System activity logging

The system applies a 60-second login cooldown after
five failed login attempts.

## Payment Disclaimer

This system was developed for academic purposes.

GCash and Maya payments are simulated for demonstration
and testing. The system does not process actual financial
transactions or transfer real money.

## Academic Information

- Project Title: Car Rental System
- Subject: Event-Driven Programming
- Program: Bachelor of Science in Information Technology
- Institution: Southern Leyte State University

## Developer

Developed by: Jia S. Puda

## Acknowledgment

This project was developed as an academic requirement
to demonstrate event-driven programming, database
management, web development, and system integration.