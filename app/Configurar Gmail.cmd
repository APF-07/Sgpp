@echo off
setlocal
where.exe pwsh.exe >nul 2>&1
if errorlevel 1 (
    powershell.exe -NoLogo -NoProfile -File "%~dp0configurar_gmail.ps1"
) else (
    pwsh.exe -NoLogo -NoProfile -File "%~dp0configurar_gmail.ps1"
)
if errorlevel 1 echo No se completo la configuracion.
pause
