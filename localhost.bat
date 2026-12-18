@echo off
chcp 65001 >nul
rem Chạy web tại http://localhost:8000 (địa chỉ đã khai báo với Google/Facebook để đăng nhập mạng xã hội trên máy này)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0localhost.ps1" %*
pause
