# Loan Utilization Tracking Web Application

A comprehensive loan document tracking and verification system with AI-powered validation, offline support, and multi-role authentication.

## 🚀 Features

### Authentication System

- **Super Admin**: Complete system management, admin creation/management
- **Admin**: Document review, approval/rejection, user management
- **User**: Document upload with geolocation, mobile OTP authentication

### Core Functionality

- 📱 **Mobile OTP Authentication** via Twilio API
- 🤖 **AI Document Validation** using Google Gemini/OpenRouter APIs
- 📍 **Geolocation Tracking** for all uploads
- 📴 **Offline Support** with IndexedDB and Service Worker
- 🔄 **Background Sync** when connection is restored
- 📊 **Real-time Dashboard** for all user roles
- 🔐 **Secure File Upload** with validation and metadata

### Technical Stack

- **Frontend**: HTML5, CSS3, Bootstrap 5, JavaScript (ES6+)
- **Backend**: PHP 8+, MySQL 8+
- **APIs**: Twilio (OTP), Google Gemini/OpenRouter (AI)
- **PWA**: Service Worker, IndexedDB, Web App Manifest
- **Security**: Password hashing, CSRF protection, input sanitization

## 📋 Prerequisites

- PHP 8.0 or higher
- MySQL 8.0 or higher
- Apache/Nginx web server
- Composer (for dependency management)
- Twilio Account (for OTP functionality)
- AI API Key (Google Gemini or OpenRouter)

## 🛠️ Installation

### 1. Clone/Download the Project

```bash
# If using Git
git clone <your-repo-url>
cd loan-tracking-app

# Or extract the downloaded files to your web server directory
```

### 2. Install Dependencies

```bash
# Install Twilio SDK via Composer
composer install
```

### 3. Database Setup

```sql
-- Create database
CREATE DATABASE loan_tracking_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Import the database structure (tables will be created automatically)
-- Or run the following SQL commands:

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE DEFAULT NULL,
    mobile VARCHAR(15) UNIQUE DEFAULT NULL,
    password VARCHAR(255) DEFAULT NULL,
    role ENUM('superadmin', 'admin', 'user') DEFAULT 'user',
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE otp_verification (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    otp_code VARCHAR(6) NOT NULL,
    expiry_time TIMESTAMP NOT NULL,
    is_verified TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE uploads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_type VARCHAR(100) NOT NULL,
    geo_location TEXT,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ai_result TEXT,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    admin_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Insert default Super Admin
INSERT INTO users (name, email, password, role, status)
VALUES ('Super Admin', 'superadmin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'superadmin', 'active');
-- Password: 'password' (change immediately after first login)
```

### 4. Environment Configuration

#### Setup Environment Variables

```bash
# Copy the example environment file
cp .env.example .env
```

Edit the `.env` file with your actual configuration values:

```env
# Database Configuration
DB_HOST=localhost
DB_USERNAME=your_db_username
DB_PASSWORD=your_db_password
DB_NAME=loan_tracking_db

# Twilio API Configuration (for OTP SMS)
TWILIO_ACCOUNT_SID=your_twilio_account_sid
TWILIO_AUTH_TOKEN=your_twilio_auth_token
TWILIO_PHONE_NUMBER=your_twilio_phone_number

# AI API Keys Configuration
GEMINI_API_KEY=your_gemini_api_key
OPENROUTER_API_KEY=your_openrouter_api_key
OPENAI_API_KEY=your_openai_api_key

# Application Configuration
APP_URL=https://your-domain.com
```

#### Get API Keys

1. **Twilio API**: Sign up at [https://console.twilio.com/](https://console.twilio.com/)
2. **Google Gemini API**: Get key from [https://makersuite.google.com/app/apikey](https://makersuite.google.com/app/apikey)
3. **OpenRouter API**: Get key from [https://openrouter.ai/keys](https://openrouter.ai/keys)
4. **OpenAI API**: Get key from [https://platform.openai.com/api-keys](https://platform.openai.com/api-keys)

**⚠️ Security Note**: Never commit your `.env` file to version control. It's already added to `.gitignore`.

### 5. File Permissions

```bash
# Make upload directory writable
chmod 755 assets/uploads/
chmod 644 assets/uploads/.htaccess

# Set proper permissions for PHP files
chmod 644 public/*.php
chmod 644 includes/*.php
```

### 6. Web Server Configuration

#### Apache (.htaccess)

Create `.htaccess` in the project root:

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.*)$ public/$1 [L]

# Security headers
Header always set X-Content-Type-Options "nosniff"
Header always set X-Frame-Options "SAMEORIGIN"
Header always set X-XSS-Protection "1; mode=block"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
```

#### Nginx

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /path/to/loan-tracking-app/public;
    index index.php index.html;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.0-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location /assets/uploads/ {
        internal;
    }
}
```

## 🔐 Default Login Credentials

### Super Admin

- **Email**: superadmin@example.com
- **Password**: password
- **⚠️ Important**: Change password immediately after first login

### Creating Additional Admins

1. Login as Super Admin
2. Go to Super Admin Dashboard
3. Use "Create New Admin" form
4. Provide name, email, and password

### User Registration

- Users register via mobile number + OTP
- No pre-registration required
- OTP sent via Twilio SMS

## 🎯 Usage Guide

### For Users

1. **Login**: Enter mobile number and name to receive OTP
2. **Upload Documents**: Select files, location is captured automatically
3. **Track Status**: View upload history with color-coded status
4. **Offline Support**: Upload even without internet connection

### For Admins

1. **Login**: Use email/password credentials
2. **Review Documents**: View all user uploads with AI validation results
3. **Approve/Reject**: Update document status with notes
4. **Bulk Actions**: Process multiple documents at once
5. **AI Re-validation**: Request new AI analysis if needed

### For Super Admins

1. **System Overview**: Complete dashboard with statistics
2. **Admin Management**: Create, activate, deactivate admin accounts
3. **System Monitoring**: View recent activity and system health

## 🤖 AI Integration Setup

### Google Gemini API

1. Create Google Cloud Project
2. Enable Gemini API
3. Generate API key
4. Update `ai_validate.php` with your key

### OpenRouter API

1. Sign up at OpenRouter.ai
2. Get API key from dashboard
3. Update `ai_validate.php` with your key
4. Choose preferred model (GPT-4, Claude, etc.)

## 📱 Twilio SMS Setup

### Account Setup

1. Create Twilio account
2. Get Account SID, Auth Token, Phone Number
3. Update `otp_request.php` with credentials
4. Test with your mobile number

### Webhook Configuration

```php
// Optional: Set webhook URL for delivery status
$message = $client->messages->create(
    $to_number,
    [
        'from' => $twilio_phone,
        'body' => $message,
        'statusCallback' => 'https://your-domain.com/webhook/sms-status'
    ]
);
```

## 🔧 Customization

### Adding Custom File Types

Edit `upload.php` and `app.js`:

```php
// PHP validation
$allowed_types = [
    'image/jpeg', 'image/png', 'image/gif', 'image/webp',
    'video/mp4', 'video/webm', 'video/ogg',
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    // Add your custom types here
    'application/vnd.ms-excel',
    'text/csv'
];
```

```javascript
// JavaScript validation
allowedFileTypes: [
  "image/jpeg",
  "image/png",
  "image/gif",
  "image/webp",
  "video/mp4",
  "video/webm",
  "video/ogg",
  "application/pdf",
  "application/msword",
  "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
  // Add your custom types here
  "application/vnd.ms-excel",
  "text/csv",
];
```

### Custom AI Validation Prompts

Edit `ai_validate.php` `buildValidationPrompt()` function:

```php
function buildValidationPrompt($file_type, $geo_location) {
    // Customize this prompt based on your specific requirements
    return "Analyze this loan document for authenticity...";
}
```

### Styling Customization

- Edit `assets/css/style.css` for custom styles
- Modify Bootstrap classes in HTML templates
- Update CSS variables in `:root` selector

## 🔒 Security Features

### Environment Variables Security

This application now uses environment variables (`.env` file) for all sensitive configuration:

- ✅ **API Keys Protection**: All API keys are stored in `.env` file, not in source code
- ✅ **Database Credentials**: DB credentials are environment-specific
- ✅ **Version Control Safety**: `.env` is in `.gitignore`, preventing accidental commits
- ✅ **Environment Separation**: Different configs for development/staging/production
- ✅ **Easy Key Rotation**: Change keys without modifying source code

### Other Security Measures

- ✅ Password hashing with `password_hash()`
- ✅ SQL injection prevention with prepared statements
- ✅ CSRF protection with tokens
- ✅ Input sanitization and validation
- ✅ File type and size validation
- ✅ Session security with regeneration
- ✅ Secure headers in .htaccess
- ✅ Rate limiting for OTP requests

### Additional Security Recommendations

```php
// Add to .htaccess for enhanced security
Header always set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline' cdn.jsdelivr.net cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' cdn.jsdelivr.net cdnjs.cloudflare.com; img-src 'self' data: *; font-src 'self' cdnjs.cloudflare.com;"
Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
```

## 🚀 Production Deployment

### Pre-deployment Checklist

- [ ] Copy `.env.example` to `.env` and configure all values
- [ ] Change all default passwords
- [ ] Update API keys with production credentials
- [ ] Enable HTTPS/SSL
- [ ] Configure proper error logging
- [ ] Set up database backups
- [ ] Test all functionality thoroughly
- [ ] Configure firewall rules
- [ ] Set up monitoring and alerts
- [ ] Verify `.env` is in `.gitignore` and not committed

### Environment Variables

Create `.env` file for sensitive data:

```env
DB_HOST=localhost
DB_USERNAME=prod_user
DB_PASSWORD=secure_password
DB_NAME=loan_tracking_prod
TWILIO_SID=your_production_sid
TWILIO_TOKEN=your_production_token
TWILIO_PHONE=your_production_phone
GEMINI_API_KEY=your_production_key
```

### Performance Optimization

```php
// Enable OPcache in php.ini
opcache.enable=1
opcache.memory_consumption=128
opcache.interned_strings_buffer=8
opcache.max_accelerated_files=4000
opcache.revalidate_freq=2

// Configure MySQL for production
innodb_buffer_pool_size=1G
innodb_log_file_size=256M
query_cache_size=32M
```

## 🔧 Troubleshooting

### Common Issues

#### Database Connection Failed

```bash
# Check MySQL status
sudo systemctl status mysql

# Check database credentials in includes/db.php
# Verify user permissions
GRANT ALL PRIVILEGES ON loan_tracking_db.* TO 'username'@'localhost';
FLUSH PRIVILEGES;
```

#### File Upload Errors

```php
// Check PHP upload limits in php.ini
upload_max_filesize=10M
post_max_size=10M
max_file_uploads=20

// Verify directory permissions
chmod 755 assets/uploads/
chown www-data:www-data assets/uploads/
```

#### OTP Not Received

- Verify Twilio credentials
- Check phone number format (+countrycode)
- Confirm Twilio account balance
- Test with Twilio console

#### AI Validation Failing

- Verify API key validity
- Check API rate limits
- Monitor API response in browser dev tools
- Review error logs

#### Offline Functionality Not Working

- Ensure HTTPS is enabled (required for Service Worker)
- Check browser developer console for errors
- Verify IndexedDB is supported and enabled
- Test Service Worker registration

### Debug Mode

Enable debug logging by adding to relevant PHP files:

```php
// Add at top of PHP files for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Log specific debug info
error_log("Debug: " . print_r($data, true));
```

## 📊 Monitoring & Analytics

### Key Metrics to Track

- User registration rate
- Document upload success rate
- AI validation accuracy
- Admin response time
- System uptime
- Storage usage

### Log Files to Monitor

```bash
# Apache/Nginx access and error logs
tail -f /var/log/apache2/access.log
tail -f /var/log/apache2/error.log

# PHP error logs
tail -f /var/log/php8.0-fpm.log

# MySQL slow query log
tail -f /var/log/mysql/mysql-slow.log

# Application-specific logs
tail -f logs/app.log
```

## 🤝 Contributing

### Development Setup

```bash
# Clone repository
git clone <repo-url>
cd loan-tracking-app

# Install dependencies
composer install
npm install  # if using Node.js tools

# Set up development database
mysql -u root -p < database/schema.sql

# Configure environment
cp .env.example .env
# Edit .env with development values
```

### Code Standards

- Follow PSR-12 coding standards for PHP
- Use meaningful variable and function names
- Add comments for complex logic
- Validate all user inputs
- Use prepared statements for database queries

### Testing

```bash
# Run PHP unit tests
composer test

# Manual testing checklist
# - User registration and login
# - File upload with various formats
# - Offline functionality
# - Admin approval workflow
# - AI validation responses
```

## 📝 API Documentation

### Upload Endpoint

```http
POST /public/upload.php
Content-Type: multipart/form-data

Parameters:
- file: File to upload (required)
- geo_location: JSON string with location data (optional)

Response:
{
    "success": true,
    "message": "File uploaded successfully",
    "upload_id": 123
}
```

### AI Validation Endpoint

```http
POST /public/ai_validate.php
Content-Type: application/json

{
    "upload_id": 123,
    "file_path": "path/to/file.pdf",
    "file_type": "application/pdf"
}

Response:
{
    "success": true,
    "result": "AI validation report...",
    "confidence": 85
}
```

## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## 🆘 Support

For support and questions:

1. **Documentation**: Check this README first
2. **Issues**: Create GitHub issue with detailed description
3. **Email**: contact@yourcompany.com
4. **Community**: Join our Discord/Slack

### Support Information Needed

When reporting issues, please include:

- PHP version (`php -v`)
- MySQL version
- Browser and version
- Steps to reproduce
- Error messages from logs
- Screenshots if applicable

---

## 🙏 Acknowledgments

- Bootstrap team for the excellent CSS framework
- Twilio for reliable SMS services
- Google/OpenAI for AI API services
- Font Awesome for beautiful icons
- All contributors and testers

---

**Made with ❤️ for secure loan document management**
