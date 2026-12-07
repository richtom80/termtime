@echo off
rem termtime for Windows: runs the Python CLI that sits next to this file.
set "TT=%~dp0termtime"
if exist "%~dp0..\python\python.exe" goto usebundled
where py >nul 2>nul
if not errorlevel 1 goto usepy
where python >nul 2>nul
if not errorlevel 1 goto usepython
echo termtime needs Python 3. Install it with:  winget install Python.Python.3.12 1>&2
exit /b 9009
:usebundled
"%~dp0..\python\python.exe" "%TT%" %*
exit /b %errorlevel%
:usepy
py -3 "%TT%" %*
exit /b %errorlevel%
:usepython
python "%TT%" %*
exit /b %errorlevel%
