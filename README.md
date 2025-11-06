# 🏢 XentroMall - Mall Stall Management System

A comprehensive web-based management system for mall stall rentals, tenant applications, and administrative operations.

## ✨ Features

### For Tenants
- 🏪 Browse available stalls with detailed information
- 📝 Submit rental applications online
- 💳 Payment submission and tracking
- 🔔 Real-time notifications
- 📄 Document upload and management
- 🔄 Lease renewal requests
- 🛠️ Maintenance request submission
- 👤 Profile management

### For Administrators
- 📊 Comprehensive dashboard with analytics
- ✅ Application review and approval system
- 💰 Payment approval and tracking
- 🏗️ Stall management (add, edit, delete)
- 📧 Email notifications to tenants
- 📱 SMS notifications (Twilio integration)
- 📈 Financial and occupancy reports
- 🔐 Work permit management
- 📋 BIR document processing
- 📜 Contract generation and management

## 🛠️ Technology Stack

- **Backend:** PHP 7.4+
- **Database:** MySQL
- **Email:** PHPMailer
- **SMS:** Twilio API
- **Frontend:** HTML5, CSS3, JavaScript
- **Styling:** TailwindCSS, Custom CSS
- **Icons:** Lucide Icons

## 📋 Requirements

- PHP 7.4 or higher
- MySQL 5.7 or higher
- Apache/Nginx web server
- Composer (for dependencies)
- PHPMailer (included in vendor)

## 🚀 Installation

### 1. Clone the repository
```bash
git clone https://github.com/YOUR_USERNAME/XentroMall.git
cd XentroMall
```

### 2. Install dependencies
```bash
composer install
```

### 3. Configure database
```bash
# Create a MySQL database
mysql -u root -p
CREATE DATABASE xentromall;
```

### 4. Import database schema
```bash
mysql -u root -p xentromall < database/xentromall.sql
```

### 5. Configure application
```bash
# Copy config template
cp config.example.php config.php

# Edit config.php with your database credentials
nano config.php
```

### 6. Set permissions
```bash
chmod 755 uploads/
chmod 644 config.php
```

### 7. Start development server
```bash
php -S localhost:8000
```

Visit: `http://localhost:8000`

## ⚙️ Configuration

### Database Configuration
Edit `config.php`:
```php
$host = 'localhost';
$db   = 'xentromall';
$user = 'your_username';
$pass = 'your_password';
```

### Email Configuration
Configure SMTP settings in files that use PHPMailer:
- `approval.php`
- `payment_approval.php`
- `renewal_approval.php`

### SMS Configuration (Optional)
Add Twilio credentials in `send_twilio_debug.php`

## 📁 Project Structure

```
XentroMall/
├── admin_*.php          # Admin panel pages
├── tenant_*.php         # Tenant pages
├── config.php           # Database configuration
├── index.php            # Landing page
├── login.php            # Authentication
├── uploads/             # User uploaded files
├── img/                 # Static images
├── templates/           # Print templates
├── vendor/              # PHP dependencies
└── database/            # SQL files
```

## 🔐 Default Credentials

**Admin Account:**
- Username: `admin`
- Password: `admin123`

**⚠️ Change default credentials after first login!**

## 📸 Screenshots

### Admin Dashboard
Modern card-based interface with real-time statistics and application management.

### Stall Listings
Beautiful grid layout with filtering and search capabilities.

### Application Review
Streamlined approval process with document viewing.

## 🤝 Contributing

Contributions are welcome! Please follow these steps:

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

## 📝 License

This project is licensed under the MIT License - see the LICENSE file for details.

## 👨‍💻 Author

**Jai**

## 🐛 Bug Reports

Found a bug? Please open an issue on GitHub with:
- Description of the bug
- Steps to reproduce
- Expected behavior
- Screenshots (if applicable)

## 📞 Support

For support, email: support@xentromall.com

---

Made with ❤️ for efficient mall management
