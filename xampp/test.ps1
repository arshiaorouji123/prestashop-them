# CI only: installs the package on a real XAMPP for Windows and checks the shop in it.
# The installation itself happens in Chrome, like a user does it: installer/test-shop.js.
param([Parameter(Mandatory)][string]$Zip, [Parameter(Mandatory)][string]$Folder, [string]$Xampp = '8.2.12')
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$env:GOLBARG_CI = '1'
$version = $Xampp
$found = $false
foreach ($name in "xampp-windows-x64-$version-0-VS16.zip", "xampp-portable-windows-x64-$version-0-VS16.zip") {
    curl.exe -sSfL --retry 3 -A 'curl' -o "$env:TEMP\xampp.zip" "https://downloads.sourceforge.net/project/xampp/XAMPP%20Windows/$version/$name"
    if ($LASTEXITCODE -eq 0 -and (Get-Item "$env:TEMP\xampp.zip").Length -gt 50MB) { $found = $true; break }
}
if (-not $found) { throw 'XAMPP could not be downloaded' }
7z x "$env:TEMP\xampp.zip" -oC:\ -y | Out-Null
7z x $Zip -oC:\xampp\htdocs -y | Out-Null
# The build machine has its own OpenSSL settings; a normal PC does not. Hide them.
$env:OPENSSL_CONF = $null
foreach ($dir in "$env:ProgramFiles\Common Files\SSL", "${env:ProgramFiles(x86)}\Common Files\SSL", 'C:\usr\local\ssl') {
    if (Test-Path "$dir\openssl.cnf") { Rename-Item "$dir\openssl.cnf" 'openssl.cnf.hidden' }
}

# What PHP reported, shortest useful form.
function Get-PhpErrors {
    $lines = Get-Content C:\xampp\apache\logs\error.log -ErrorAction SilentlyContinue | Where-Object { $_ -match 'Fatal|warmup failed|child process' -and $_ -notmatch '_DB_PREFIX_' }
    ($lines | ForEach-Object { $_ -replace '^(\[[^\]]*\] )+', '' -replace '\\\\', '/' } | ForEach-Object { $_.Substring(0, [Math]::Min(500, $_.Length)) } | Select-Object -Unique -Last 6) -join ' | '
}

Stop-Service W3SVC, WAS -Force -ErrorAction SilentlyContinue

# The zip edition of XAMPP uses paths without a drive letter, so everything must start from C:.
Set-Location C:\xampp
$key = C:\xampp\php\php.exe -r "echo @openssl_pkey_new() ? 'works' : 'fails';"
Write-Host "::notice title=OpenSSL without our installer::$key"
if ("$key" -notmatch 'fails') { throw "This machine still has an openssl.cnf, so the test does not match a normal PC: $key" }
if ($Folder -eq 'golbarg8') {
    # A php.ini edited by hand: openssl switched on several times. The other package gets the untouched file.
    Add-Content C:\xampp\php\php.ini "`r`nextension=openssl`r`nextension=php_openssl.dll`r`nextension=openssl ; again"
    $warning = cmd /c "C:\xampp\php\php.exe -v 2>&1"
    if ("$warning" -notmatch 'already loaded') { throw "The php.ini for this test has no double extension: $warning" }
}
cmd /c "C:\xampp\htdocs\$Folder\install-xampp.bat 2>&1" | Tee-Object "$env:TEMP\install.log"
if ($LASTEXITCODE -ne 0) { throw "install-xampp.bat failed: $((Get-Content "$env:TEMP\install.log" -Tail 25) -join ' | ')" }
$warning = "$(Get-Content "$env:TEMP\install.log") $(cmd /c "C:\xampp\php\php.exe -v 2>&1")"
if ($warning -match 'Warning') { throw "PHP still warns: $warning" }
$url = Get-Content "C:\xampp\htdocs\$Folder\golbarg-setup\address.txt"
if ($url -ne "http://localhost/$Folder/") { throw "Wrong address: $url" }

$ready = $false
$alive = 0
foreach ($try in 1..60) {
    # MariaDB of XAMPP sometimes quits while starting on these machines; start it again, as a user would.
    if (-not (Get-Process mysqld -ErrorAction SilentlyContinue)) {
        Write-Host 'Starting MySQL'
        Start-Process C:\xampp\mysql\bin\mysqld.exe '--defaults-file=C:\xampp\mysql\bin\my.ini', '--standalone' -WorkingDirectory C:\xampp -WindowStyle Hidden
        Start-Sleep 5
    }
    $ping = cmd /c "C:\xampp\mysql\bin\mysqladmin.exe -u root -h 127.0.0.1 --connect-timeout=5 ping 2>&1"
    # It can also quit just after answering, so ask for a quiet half minute.
    $alive = if ("$ping" -match 'alive') { $alive + 1 } else { 0 }
    if ($alive -ge 15) { $ready = $true; break }
    Start-Sleep 2
}
if (-not $ready) { throw "MySQL of XAMPP did not start: $ping | $(netstat -ano | Select-String ':3306') | $(Get-Process mysqld -ErrorAction SilentlyContinue) | $((Get-Content C:\xampp\mysql\data\mysql_error.log -Tail 5 -ErrorAction SilentlyContinue) -join ' | ')" }
Start-Process C:\xampp\apache\bin\httpd.exe -WorkingDirectory C:\xampp\apache -WindowStyle Hidden
Start-Sleep 5
# Like a user who presses Start again when MySQL has stopped. For version 8 the test stops it on purpose.
Set-Content "$env:TEMP\mysql.ps1" @'
while ($true) {
    if (-not (Get-Process mysqld -ErrorAction SilentlyContinue)) {
        Start-Process C:\xampp\mysql\bin\mysqld.exe '--defaults-file=C:\xampp\mysql\bin\my.ini', '--standalone' -WorkingDirectory C:\xampp -WindowStyle Hidden
    }
    Start-Sleep 10
}
'@
Start-Process pwsh '-File', "$env:TEMP\mysql.ps1" -WindowStyle Hidden
if ($Folder -eq 'golbarg8') { $env:STOP_MYSQL = '1' }
$env:CHROME = "$env:ProgramFiles\Google\Chrome\Application\chrome.exe"
node "$PSScriptRoot\..\installer\test-shop.js" $url "$PSScriptRoot\..\shots" 2>&1 | Tee-Object "$env:TEMP\shop.log"
if ($LASTEXITCODE -ne 0) {
    $db = cmd /c "C:\xampp\mysql\bin\mysql.exe -u root -h 127.0.0.1 --connect-timeout=5 -e `"show full processlist`" 2>&1" | Where-Object { $_ -notmatch 'system user' }
    $log = Get-Content C:\xampp\mysql\data\mysql_error.log -Tail 60 | Where-Object { $_ -match 'ERROR|Warning|semaphore|assert|exception|waited|Version' } | Select-Object -Last 14
    Write-Host "::error title=MySQL::$([Environment]::OSVersion.Version) || $($db -join ' / ') || $($log -join ' | ')"
    throw "$((Get-Content "$env:TEMP\shop.log" -Tail 12) -join ' | ') || Apache: $(Get-PhpErrors)"
}
$errors = Get-PhpErrors
if ($errors) { Write-Host "::notice title=PHP errors in the log::$errors" }
if (Test-Path "C:\xampp\htdocs\$Folder\install") { throw 'The install folder was not removed' }
if (Test-Path "C:\xampp\htdocs\$Folder\golbarg-setup\token.php") { throw 'The setup token was not removed' }
$left = if (Test-Path "C:\xampp\htdocs\$Folder\golbarg-setup") { (Get-ChildItem "C:\xampp\htdocs\$Folder\golbarg-setup").Name -join ', ' } else { 'nothing' }
Write-Host "::notice title=Works on XAMPP $version::$Folder, with $(C:\xampp\php\php.exe -r 'echo PHP_VERSION;'). Left in golbarg-setup: $left"
