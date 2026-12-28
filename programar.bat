@echo off
schtasks /create /f /tn "AMAZING COOP rank" /sc minute /mo 30 /tr "wscript.exe \"%~dp0oculto.vbs\""
pause
