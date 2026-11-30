@echo off
setlocal EnableExtensions DisableDelayedExpansion

set "PROJECT_DIR=%~dp0"
rem Prefer SMS_PHP_EXE from Windows; otherwise read it from the project .env.
if not defined SMS_PHP_EXE if exist "%PROJECT_DIR%.env" for /f "usebackq tokens=1,* delims==" %%A in ("%PROJECT_DIR%.env") do if /i "%%A"=="SMS_PHP_EXE" set "SMS_PHP_EXE=%%~B"
if not defined SMS_PHP_EXE set "SMS_PHP_EXE=C:\Program Files\PHP\v8.5.13\php.exe"
if defined SMS_PHP_EXE set "SMS_PHP_EXE=%SMS_PHP_EXE:/=\%"
if not exist "%SMS_PHP_EXE%" (
    where php >nul 2>&1
    if errorlevel 1 (
        echo [%date% %time%] PHP CLI not found. Set SMS_PHP_EXE or install PHP in PATH.
        exit /b 1
    )
    set "SMS_PHP_EXE=php"
)

cd /d "%PROJECT_DIR%"
if not exist "application\logs" mkdir "application\logs"
set "LOG=application\logs\promo_mailer.log"
if exist "%LOG%" for %%A in ("%LOG%") do if %%~zA GTR 10485760 move /Y "%LOG%" "%LOG%.1" >nul 2>&1

echo. >> "%LOG%"
echo [%date% %time%] START promo_mailer >> "%LOG%"
"%SMS_PHP_EXE%" index.php promo_mailer process >> "%LOG%" 2>&1
set "EXIT_CODE=%ERRORLEVEL%"
echo [%date% %time%] END promo_mailer exit=%EXIT_CODE% >> "%LOG%"

exit /b %EXIT_CODE%
