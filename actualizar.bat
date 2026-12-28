@echo off
cd /d "%~dp0"
"C:\xampp\php\php.exe" exportar.php
if errorlevel 1 goto fin
set "GIT="
for /d %%D in ("%LOCALAPPDATA%\GitHubDesktop\app-*") do if exist "%%D\resources\app\git\cmd\git.exe" set "GIT=%%D\resources\app\git\cmd\git.exe"
if not defined GIT echo No encontre git de GitHub Desktop & goto fin
if not exist .git (
  "%GIT%" init
  "%GIT%" symbolic-ref HEAD refs/heads/main
  "%GIT%" remote add origin https://github.com/AsphyxiaAC/amazing-coop.git
)
"%GIT%" remote set-url origin https://github.com/AsphyxiaAC/amazing-coop.git
"%GIT%" -c credential.helper=manager fetch origin
if errorlevel 1 goto fin
"%GIT%" reset -q origin/main
"%GIT%" add index.html datos.js img
"%GIT%" -c user.name=AsphyxiaAC -c user.email=AsphyxiaAC@users.noreply.github.com commit -q -m "actualiza rank"
"%GIT%" -c credential.helper=manager push origin main
if not errorlevel 1 echo Web actualizada.
:fin
if not "%1"=="auto" pause
