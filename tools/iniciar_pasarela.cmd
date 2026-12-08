@echo off
setlocal
where py >nul 2>nul
if not errorlevel 1 (
    py -3 "%~dp0pasarela_simulada.py"
    exit /b
)
set "HUERTICUT_PY=%USERPROFILE%\.cache\codex-runtimes\codex-primary-runtime\dependencies\python\python.exe"
if exist "%HUERTICUT_PY%" (
    "%HUERTICUT_PY%" "%~dp0pasarela_simulada.py"
    exit /b
)
echo Se necesita Python 3 para iniciar la pasarela simulada.
exit /b 1
