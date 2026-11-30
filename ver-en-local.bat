@echo off
REM Abre la web en tu ordenador (necesita Python instalado: https://www.python.org)
cd /d "%~dp0public"
start "" http://localhost:8000
python -m http.server 8000
