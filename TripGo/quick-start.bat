@echo off
echo ========================================
echo    TripGO Ride-Sharing System Setup
echo ========================================
echo.

echo Step 1: Starting XAMPP services...
echo Please make sure XAMPP is installed and start Apache + MySQL manually
echo.

echo Step 2: Opening setup pages...
echo.

echo Opening phpMyAdmin to create database...
start http://localhost/phpmyadmin
echo.
echo Please create database named: tripgo_booking
echo.

timeout /t 5 /nobreak > nul

echo Opening TripGO setup page...
start http://localhost/TripGO/setup.php
echo.

timeout /t 3 /nobreak > nul

echo Opening TripGO homepage...
start http://localhost/TripGO/
echo.

echo ========================================
echo Setup Complete!
echo ========================================
echo.
echo Default Admin Login:
echo Username: admin
echo Password: admin123
echo.
echo Access URLs:
echo - Homepage: http://localhost/TripGO/
echo - Admin: http://localhost/TripGO/auth/login.php
echo - Setup: http://localhost/TripGO/setup.php
echo.
echo Press any key to exit...
pause > nul
