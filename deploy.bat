@echo off
echo [1/3] Pakowanie plikow aplikacji...
tar.exe -czf app.tar.gz --exclude=.git --exclude=_deploy_tmp --exclude=app.tar.gz --exclude=memes.db --exclude=.env --exclude=meme --exclude=sessions --exclude=run.bat --exclude=deploy.bat .

if exist _deploy_tmp goto :skip_mkdir
mkdir _deploy_tmp
:skip_mkdir

cd _deploy_tmp
if exist node_modules\ssh2 goto :skip_npm
echo [2/3] Przygotowywanie srodowiska (instalacja ssh2)...
call npm init -y >nul 2>&1
call npm install ssh2 --no-audit --no-fund >nul 2>&1
:skip_npm
cd ..

echo [3/3] Przesylanie i rozpakowywanie na serwerze...
node _deploy_tmp/run_deploy.js

if exist app.tar.gz del app.tar.gz
echo Gotowe!
