# Loan Tracking App Setup Script for Windows
# This script helps set up the environment for the loan tracking application

Write-Host "🚀 Loan Tracking App Setup Script" -ForegroundColor Green
Write-Host "==================================" -ForegroundColor Green
Write-Host ""

# Check if .env file exists
if (Test-Path ".env") {
    Write-Host "✅ .env file already exists" -ForegroundColor Green
    $recreate = Read-Host "Do you want to recreate it? (y/N)"
    if ($recreate -match "^[Yy]$") {
        Remove-Item ".env"
    } else {
        Write-Host "Using existing .env file" -ForegroundColor Yellow
    }
}

# Create .env from example if it doesn't exist
if (-not (Test-Path ".env")) {
    if (Test-Path ".env.example") {
        Copy-Item ".env.example" ".env"
        Write-Host "✅ Created .env file from .env.example" -ForegroundColor Green
        Write-Host "⚠️  Please edit .env file and add your API keys!" -ForegroundColor Yellow
    } else {
        Write-Host "❌ .env.example file not found!" -ForegroundColor Red
        exit 1
    }
}

# Check if composer.json exists and install dependencies
if (Test-Path "composer.json") {
    Write-Host "📦 Installing PHP dependencies via Composer..." -ForegroundColor Blue
    if (Get-Command composer -ErrorAction SilentlyContinue) {
        composer install
        Write-Host "✅ Composer dependencies installed" -ForegroundColor Green
    } else {
        Write-Host "⚠️  Composer not found. Please install manually with: composer install" -ForegroundColor Yellow
    }
} else {
    Write-Host "⚠️  composer.json not found. Creating basic composer.json for Twilio..." -ForegroundColor Yellow
    @"
{
    "require": {
        "twilio/sdk": "^7.0"
    }
}
"@ | Out-File -FilePath "composer.json" -Encoding UTF8
    if (Get-Command composer -ErrorAction SilentlyContinue) {
        composer install
        Write-Host "✅ Created composer.json and installed Twilio SDK" -ForegroundColor Green
    } else {
        Write-Host "⚠️  Please install Composer and run: composer install" -ForegroundColor Yellow
    }
}

# Create uploads directory if it doesn't exist
if (-not (Test-Path "assets\uploads")) {
    New-Item -ItemType Directory -Path "assets\uploads" -Force | Out-Null
    Write-Host "✅ Created assets/uploads directory" -ForegroundColor Green
}

# Create uploads .htaccess for security
@"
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
"@ | Out-File -FilePath "assets\uploads\.htaccess" -Encoding UTF8
Write-Host "✅ Created security .htaccess for uploads directory" -ForegroundColor Green

# Create .gitkeep for uploads directory
New-Item -ItemType File -Path "assets\uploads\.gitkeep" -Force | Out-Null
Write-Host "✅ Created .gitkeep for uploads directory" -ForegroundColor Green

Write-Host ""
Write-Host "🎉 Setup Complete!" -ForegroundColor Green
Write-Host "====================" -ForegroundColor Green
Write-Host ""
Write-Host "Next steps:" -ForegroundColor Cyan
Write-Host "1. Edit .env file and add your API keys:" -ForegroundColor White
Write-Host "   - Database credentials" -ForegroundColor Gray
Write-Host "   - Twilio credentials (for OTP)" -ForegroundColor Gray
Write-Host "   - AI API keys (Gemini/OpenRouter/OpenAI)" -ForegroundColor Gray
Write-Host ""
Write-Host "2. Create database and import schema:" -ForegroundColor White
Write-Host "   - Create MySQL database: loan_tracking_db" -ForegroundColor Gray
Write-Host "   - Import database_setup.sql or let the app create tables" -ForegroundColor Gray
Write-Host ""
Write-Host "3. Configure your web server to point to this directory" -ForegroundColor White
Write-Host ""
Write-Host "4. Access the application and login with default super admin:" -ForegroundColor White
Write-Host "   Email: superadmin@example.com" -ForegroundColor Gray
Write-Host "   Password: password" -ForegroundColor Gray
Write-Host "   ⚠️  Change this password immediately!" -ForegroundColor Yellow
Write-Host ""
Write-Host "📖 Check README.md for detailed setup instructions" -ForegroundColor Cyan

Read-Host "Press Enter to continue..."