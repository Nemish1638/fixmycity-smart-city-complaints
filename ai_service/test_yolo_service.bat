@echo off
curl -sS -i http://127.0.0.1:5000/health
if errorlevel 1 echo YOLO service is not responding. Start start_yolo_service.bat first.
pause
