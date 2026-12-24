@echo off
rem Double-click after copying this folder into xampp\htdocs. Prepares XAMPP and opens PrestaShop's installer.
setlocal
cd /d "%~dp0"
set "PHP=%~dp0..\..\php\php.exe"
if not exist "%PHP%" set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" (
  echo Could not find XAMPP's php.exe. Put this folder inside xampp\htdocs and try again.
  if not defined GOLBARG_CI pause
  exit /b 1
)
if not exist install\index.php (
  echo The shop is already installed. Open http://localhost/ followed by the name of this folder.
  if not defined GOLBARG_CI pause
  exit /b 1
)
rem prepare.php repairs php.ini and reports what is wrong with it, so hide the warnings of this first start.
"%PHP%" -d display_startup_errors=0 -d log_errors=0 golbarg-setup\prepare.php
if errorlevel 1 (
  if not defined GOLBARG_CI pause
  exit /b 1
)
set /p URL=<golbarg-setup\address.txt
if not defined GOLBARG_CI start "" "%URL%"
if not defined GOLBARG_CI pause
exit /b 0
