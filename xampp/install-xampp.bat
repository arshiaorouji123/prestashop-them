@echo off
rem Double-click after copying this folder into xampp\htdocs. MySQL must be running in XAMPP.
setlocal
cd /d "%~dp0"
set "PHP=%~dp0..\..\php\php.exe"
if not exist "%PHP%" set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" (
  echo Could not find XAMPP's php.exe. Put this folder inside xampp\htdocs and try again.
  if not defined GOLBARG_CI pause
  exit /b 1
)
if not exist golbarg-setup\setup.php (
  echo The shop is already installed. Open http://localhost/ followed by the name of this folder.
  if not defined GOLBARG_CI pause
  exit /b 1
)
"%PHP%" golbarg-setup\setup.php %*
set "RESULT=%ERRORLEVEL%"
if "%RESULT%"=="0" rmdir /s /q golbarg-setup
if not defined GOLBARG_CI pause
exit /b %RESULT%
