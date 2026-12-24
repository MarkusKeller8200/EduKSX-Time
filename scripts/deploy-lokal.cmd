@echo off
rem EduKSX-Time im lokalen Docker bereitstellen: startet deploy-lokal.sh aus demselben Ordner mit Git Bash.
setlocal EnableDelayedExpansion
set "GITBASH=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%GITBASH%" set "GITBASH=%LocalAppData%\Programs\Git\bin\bash.exe"
if not exist "%GITBASH%" echo Git fuer Windows fehlt: https://git-scm.com/download/win & pause & exit /b 1
"%GITBASH%" "%~dp0deploy-lokal.sh" %* & set "ENDE=!errorlevel!" & pause & exit /b !ENDE!
