@echo off
setlocal
cd /d "%~dp0"
echo FixMyCity YOLO AI service setup
where python >nul 2>nul
if errorlevel 1 (
  echo ERROR: Python was not found. Install Python 3.10 or 3.11 and enable Add Python to PATH.
  pause
  exit /b 1
)
if not exist ".venv\Scripts\python.exe" (
  echo Creating virtual environment...
  python -m venv .venv
  if errorlevel 1 goto error
)
echo Installing/checking required packages...
".venv\Scripts\python.exe" -m pip install --upgrade pip
".venv\Scripts\python.exe" -m pip install -r requirements.txt
if errorlevel 1 goto error
echo.
echo Starting YOLO service at http://127.0.0.1:5000
 echo Keep this window open while using FixMyCity.
".venv\Scripts\python.exe" yolo_service.py
if errorlevel 1 goto error
exit /b 0
:error
echo.
echo AI service failed to start. Read the error above.
pause
exit /b 1
