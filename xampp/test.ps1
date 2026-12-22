# CI only: installs the package on a real XAMPP for Windows and checks the shop in it.
param([Parameter(Mandatory)][string]$Zip)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$env:GOLBARG_CI = '1'
$version = '8.2.12'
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

Stop-Service W3SVC, WAS -Force -ErrorAction SilentlyContinue

# The zip edition of XAMPP uses paths without a drive letter, so everything must start from C:.
Set-Location C:\xampp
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
$key = C:\xampp\php\php.exe -r "echo @openssl_pkey_new() ? 'works' : 'fails';"
Write-Host "::notice title=OpenSSL without our installer::$key"
if ("$key" -notmatch 'fails') { throw "This machine still has an openssl.cnf, so the test does not match a normal PC: $key" }
$password = 'Ci-Test-83271'
cmd /c "C:\xampp\htdocs\golbarg\install-xampp.bat --yes --password=$password 2>&1" | Tee-Object "$env:TEMP\install.log"
if ($LASTEXITCODE -ne 0) { throw "Installer failed: $((Get-Content "$env:TEMP\install.log" -Tail 25) -join ' | ')" }

Start-Process C:\xampp\apache\bin\httpd.exe -WorkingDirectory C:\xampp\apache -WindowStyle Hidden
Start-Sleep 5
$base = 'http://localhost/golbarg/'
$session = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
function Get-Page([string]$url) {
    $page = Invoke-WebRequest $url -SkipHttpErrorCheck -TimeoutSec 300 -WebSession $session
    if ($page.StatusCode -ne 200) { throw "$url answered $($page.StatusCode): $($page.Content.Substring(0, [Math]::Min(600, $page.Content.Length)))" }
    Write-Host "200 $url"
    $page
}
$page = Get-Page $base
$text = [Text.Encoding]::UTF8.GetString($page.RawContentStream.ToArray())
if ($text -notmatch 'dir="rtl"|lang-rtl') { throw 'The home page is not right-to-left' }
if ($text -notmatch 'themes/golbarg/') { throw 'The theme is not active' }
if ($text -notmatch 'نرگس شیراز') { throw 'Sample products are missing' }
if ($text -notmatch '(http://localhost/golbarg/\d+-shiraz-narcissus\.html)') { throw 'No friendly product link' }
$null = Get-Page $Matches[1]
if ($text -notmatch '(http://localhost/golbarg/\d+-[\w-]+/[\w-]+\.jpg)') { throw 'No product image' }
$null = Get-Page $Matches[1]

# Log in to the back office.
$login = Get-Page "${base}panel/"
$form = @{}
foreach ($tag in [regex]::Matches(($login.Content -split 'request_password_reset')[0], '<input[^>]*>')) {
    if ($tag.Value -match 'name="([^"]+)"') {
        $name = $Matches[1]
        $form[$name] = if ($tag.Value -match 'value="([^"]*)"') { $Matches[1] } else { '' }
    }
}
$mail = $form.Keys | Where-Object { $_ -match 'email' -and $_ -notmatch 'forgot' } | Select-Object -First 1
$pass = $form.Keys | Where-Object { $_ -match 'passwd|password' } | Select-Object -First 1
if (-not $mail -or -not $pass) { throw "Login form not recognised: $($form.Keys -join ', ')" }
$form[$mail] = 'admin@example.com'; $form[$pass] = $password
$after = Invoke-WebRequest $login.BaseResponse.RequestMessage.RequestUri -Method Post -Body $form -WebSession $session -SkipHttpErrorCheck -TimeoutSec 300
$html = [Text.Encoding]::UTF8.GetString($after.RawContentStream.ToArray())
if ($html -notmatch 'nav-sidebar|admindashboard') { throw "Back office login failed ($($after.StatusCode), $($after.BaseResponse.RequestMessage.RequestUri), fields $($form.Keys -join ','), cookies $($session.Cookies.Count), $([regex]::Matches($html, '(?s)class="[^"]*alert[^"]*"[^>]*>.{0,300}').Value -join ' / '))" }
Write-Host '200 back office dashboard'
if (Test-Path C:\xampp\htdocs\golbarg\golbarg-setup) { throw 'The setup folder was not removed' }
if (Test-Path C:\xampp\htdocs\golbarg\install) { throw 'The install folder was not removed' }
Write-Host 'Everything works on XAMPP.'
