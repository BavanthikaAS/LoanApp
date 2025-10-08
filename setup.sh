#!/bin/bash

# Loan Tracking App Setup Script
# This script helps set up the environment for the loan tracking application

echo "🚀 Loan Tracking App Setup Script"
echo "=================================="
echo

# Check if .env file exists
if [ -f ".env" ]; then
    echo "✅ .env file already exists"
    read -p "Do you want to recreate it? (y/N): " recreate
    if [[ $recreate =~ ^[Yy]$ ]]; then
        rm .env
    else
        echo "Using existing .env file"
    fi
fi

# Create .env from example if it doesn't exist
if [ ! -f ".env" ]; then
    if [ -f ".env.example" ]; then
        cp .env.example .env
        echo "✅ Created .env file from .env.example"
        echo "⚠️  Please edit .env file and add your API keys!"
    else
        echo "❌ .env.example file not found!"
        exit 1
    fi
fi

# Check if composer.json exists and install dependencies
if [ -f "composer.json" ]; then
    echo "📦 Installing PHP dependencies via Composer..."
    if command -v composer &> /dev/null; then
        composer install
        echo "✅ Composer dependencies installed"
    else
        echo "⚠️  Composer not found. Please install manually with: composer install"
    fi
else
    echo "⚠️  composer.json not found. Creating basic composer.json for Twilio..."
    cat > composer.json << EOF
{
    "require": {
        "twilio/sdk": "^7.0"
    }
}
EOF
    if command -v composer &> /dev/null; then
        composer install
        echo "✅ Created composer.json and installed Twilio SDK"
    else
        echo "⚠️  Please install Composer and run: composer install"
    fi
fi

# Create uploads directory if it doesn't exist
if [ ! -d "assets/uploads" ]; then
    mkdir -p assets/uploads
    echo "✅ Created assets/uploads directory"
fi

# Create uploads .htaccess for security
cat > assets/uploads/.htaccess << EOF
# Prevent direct access to uploaded files
Options -Indexes
<Files "*">
    Order deny,allow
    Deny from all
</Files>

# Allow specific file types
<FilesMatch "\.(jpg|jpeg|png|gif|pdf|doc|docx)$">
    Order allow,deny
    Allow from all
</FilesMatch>
EOF
echo "✅ Created security .htaccess for uploads directory"

# Create .gitkeep for uploads directory
touch assets/uploads/.gitkeep
echo "✅ Created .gitkeep for uploads directory"

echo
echo "🎉 Setup Complete!"
echo "===================="
echo
echo "Next steps:"
echo "1. Edit .env file and add your API keys:"
echo "   - Database credentials"
echo "   - Twilio credentials (for OTP)"
echo "   - AI API keys (Gemini/OpenRouter/OpenAI)"
echo
echo "2. Create database and import schema:"
echo "   - Create MySQL database: loan_tracking_db"
echo "   - Import database_setup.sql or let the app create tables"
echo
echo "3. Configure your web server to point to this directory"
echo
echo "4. Access the application and login with default super admin:"
echo "   Email: superadmin@example.com"
echo "   Password: password"
echo "   ⚠️  Change this password immediately!"
echo
echo "📖 Check README.md for detailed setup instructions"