@echo off
setlocal

set "SCRIPT_DIR=%~dp0"
set "PHP_EXE="

if exist "%~dp0..\..\php\php.exe" set "PHP_EXE=%~dp0..\..\php\php.exe"
if not defined PHP_EXE if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
if not defined PHP_EXE for /f "delims=" %%P in ('where php.exe 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"

if not defined PHP_EXE (
    echo Nao encontrei o PHP do XAMPP.
    echo Inicie o XAMPP e confira se o MySQL esta ligado.
    pause
    exit /b 1
)

"%PHP_EXE%" "%SCRIPT_DIR%migrar_cadastro.php"
set "MIGRACAO_STATUS=%ERRORLEVEL%"

if "%MIGRACAO_STATUS%"=="0" (
    echo.
    echo Pronto. A estrutura do banco foi alinhada ao esquema atual.
) else (
    echo.
    echo A atualizacao nao terminou. Confira se o MySQL esta ligado no XAMPP.
)

pause
exit /b %MIGRACAO_STATUS%
