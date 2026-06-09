@echo off
echo Uruchamianie serwera Meme Battle...
echo Otworz przegladarke na http://localhost:8000
echo Aby zakonczyc, zamknij to okno.
start http://localhost:8088
php -S localhost:8088 -c php.ini
pause
