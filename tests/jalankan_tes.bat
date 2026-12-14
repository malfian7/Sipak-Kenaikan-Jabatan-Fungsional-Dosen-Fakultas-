@echo off
rem Menjalankan uji otomatis SIPAK di XAMPP (Windows). Nyalakan MySQL di XAMPP Control Panel lebih dulu.
rem Bila MySQL root memakai kata sandi:  jalankan_tes.bat --pass KATASANDI
cd /d "%~dp0"
python jalankan_tes.py %*
pause
