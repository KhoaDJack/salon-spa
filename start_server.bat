@echo off
cd /d "%~dp0"
title Luna Beauty & Spa - Local Server
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0config\start_local_domain.ps1"
if errorlevel 1 pause
