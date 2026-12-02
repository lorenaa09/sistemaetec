@echo off
setlocal

set "SCRIPT_DIR=%~dp0"
set "PHP_EXE="
set "MYSQL_EXE="

if exist "%~dp0..\..\php\php.exe" set "PHP_EXE=%~dp0..\..\php\php.exe"
if not defined PHP_EXE if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
if exist "%~dp0..\..\mysql\bin\mysql.exe" set "MYSQL_EXE=%~dp0..\..\mysql\bin\mysql.exe"
if not defined MYSQL_EXE if exist "C:\xampp\mysql\bin\mysql.exe" set "MYSQL_EXE=C:\xampp\mysql\bin\mysql.exe"

if not defined PHP_EXE (
    echo Nao encontrei o PHP do XAMPP.
    pause
    exit /b 1
)
if not defined MYSQL_EXE (
    echo Nao encontrei o MySQL do XAMPP.
    pause
    exit /b 1
)

echo Atualizando o esquema do banco...
"%PHP_EXE%" "%SCRIPT_DIR%migrar_cadastro.php"
if errorlevel 1 (
    echo A migracao nao terminou. Confira se o MySQL esta ligado no XAMPP.
    pause
    exit /b 1
)

echo Instalando a conta administrativa...
"%MYSQL_EXE%" -u root < "%SCRIPT_DIR%conta_admin.sql"
if errorlevel 1 (
    echo Nao foi possivel importar a conta. Confira o MySQL e a senha do usuario root.
    pause
    exit /b 1
)

echo Conta administrativa instalada. Agora use a tela de login.
pause
exit /b 0
