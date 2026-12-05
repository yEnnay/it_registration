# IT107 Registration System

A comprehensive registration and authentication system with advanced security features.

## Features

### 1. Registration System
- **ID Number validation** (format: xxxx-xxxx)
- **Name validation** with strict rules:
  - No special characters allowed
  - No numbers followed by letters
  - No double spaces
  - No all capital letters
  - No three consecutive identical letters
  - First letter must be capital, rest lowercase
- **Age calculation** from birthdate (legal age only - 18+)
- **Password strength indicator** (weak/medium/strong)
- **Address validation** (Purok/Street, Barangay, Municipality/City, Province, Country, Zip Code)
- **Authentication questions** (3 required questions)

### 2. Login System
- **Security features**:
  - Account lockout after failed attempts (15s, 30s, 60s)
  - Disabled back button
  - Show/hide password option
  - Lockout timer display
- **Forgot password** link appears after 2 consecutive errors

### 3. Password Recovery
- **Authentication questions** verification
- **Password change** with strength validation
- **Success/mismatch** messages

### 4. Security Features
- **Password hashing** (PHP password_hash)
- **Session management**
- **IP-based lockout tracking**
- **Input validation** (client and server-side)
- **SQL injection protection** (PDO prepared statements)

### 5. Role-Based Account Management
- **Super administrator**: creates super administrators/administrators, approves or blocks users, updates accounts, grants account-management privileges, filters by Employee ID, and permanently deletes accounts.
- **Administrator**: approves or blocks users, updates accounts, filters by Employee ID, and submits deletion requests with a reason and user details for super administrator review.
- **User**: registers as pending and can log in only after approval.
- Bootstrap login after setup: `superadmin` / `Admin@12345`; change it immediately.

## Setup Instructions

### 1. Database Setup
1. Make sure XAMPP is running
2. Open `http://localhost/IT107/setup_database.php` in your browser
3. This will create the database and all required tables

### 2. File Structure
```
IT107/
├── css/
│   └── style.css
├── js/
│   └── script.js
├── php/
│   ├── config.php
│   ├── header.php
│   └── footer.php
├── images/
├── index.php
├── register.php
├── login.php
├── logout.php
├── forgot_password.php
├── change_password.php
└── setup_database.php
```

### 3. Configuration
- Database settings are in `php/config.php`
- Default database: `it107_registration`
- Default MySQL credentials: `root` (no password)
- Configure PHP `mail()` with an SMTP/sendmail relay in XAMPP to email newly created administrator credentials. Account creation will fail if the credentials email cannot be sent.

## Usage

### 1. Registration
1. Go to `http://localhost/IT107/register.php`
2. Fill in all required fields
3. Follow the validation rules for names
4. Choose 3 authentication questions
5. Submit the form

### 2. Login
1. Go to `http://localhost/IT107/login.php`
2. Enter username and password
3. Use "Show Password" if needed
4. Account will be locked after 3 failed attempts

### 3. Password Recovery
1. After 2 failed login attempts, "Forgot Password" link appears
2. Enter username
3. Answer authentication questions
4. Set new password

## Validation Rules

### Name Fields
- **First Name**: Required, must follow capitalization rules
- **Middle Name**: Optional, but if provided, must follow validation rules
- **Last Name**: Required, must follow capitalization rules
- **Name Extension**: Optional, but if provided, must follow validation rules

### ID Number
- Format: xxxx-xxxx (4 digits, dash, 4 digits)
- Must be unique in database

### Password
- Minimum 8 characters
- Strength indicator: weak/medium/strong
- Must match confirmation password

### Address
- All fields required
- Basic input validation applied

### Authentication Questions
- 3 questions required
- Questions: "Who is your best friend in Elementary?", "What is the name of your favorite pet?", "Who is your favorite teacher in high school?"
- Answers used for password recovery

## Security Features

### Login Security
- **3 consecutive errors**: 15 seconds lockout
- **6 consecutive errors**: 30 seconds lockout  
- **9 consecutive errors**: 60 seconds lockout
- **IP-based tracking**: Prevents brute force attacks
- **Disabled back button**: Prevents navigation back to login

### Password Security
- **Hashed storage**: Passwords are hashed using PHP password_hash()
- **Strength validation**: Real-time password strength checking
- **Recovery system**: Secure password reset via authentication questions

### Input Security
- **SQL injection protection**: PDO prepared statements
- **XSS protection**: htmlspecialchars() for output
- **Input validation**: Both client-side and server-side validation

## Browser Compatibility
- Modern browsers (Chrome, Firefox, Safari, Edge)
- Responsive design for mobile devices
- JavaScript required for enhanced functionality

## Troubleshooting

### Common Issues
1. **Database connection error**: Check XAMPP is running and MySQL is started
2. **Permission denied**: Check file permissions in htdocs folder
3. **Page not found**: Ensure all files are in correct directory structure

### Error Messages
- All validation errors are displayed clearly
- Server errors are logged and displayed appropriately
- Success messages confirm successful operations

## Technical Details

### Database Schema
- **users**: Main user information
- **auth_questions**: Authentication questions and answers
- **login_attempts**: Login attempt tracking for security

### File Organization
- **CSS**: Separated styling in `css/` folder
- **JavaScript**: Client-side validation in `js/` folder  
- **PHP**: Server-side logic in `php/` folder
- **Images**: Static assets in `images/` folder

### Code Protection
- PHP and JavaScript code is not directly accessible via URL
- Source code protection implemented
- Secure session management
