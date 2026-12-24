@echo off
chcp 65001 >nul
rem Cai dat Gmail de ZomZop gui ma OTP / thu don hang that
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0cai-dat-email.ps1"
pause
