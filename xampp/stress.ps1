param([string]$Ini = '')
$ProgressPreference = 'SilentlyContinue'
curl.exe -sSfL --retry 3 -A 'curl' -o "$env:TEMP\xampp.zip" "https://downloads.sourceforge.net/project/xampp/XAMPP%20Windows/8.2.12/xampp-windows-x64-8.2.12-0-VS16.zip"
if ((Get-Item "$env:TEMP\xampp.zip" -ErrorAction SilentlyContinue).Length -lt 50MB) { curl.exe -sSfL --retry 3 -A 'curl' -o "$env:TEMP\xampp.zip" "https://downloads.sourceforge.net/project/xampp/XAMPP%20Windows/8.2.12/xampp-portable-windows-x64-8.2.12-0-VS16.zip" }
7z x "$env:TEMP\xampp.zip" -oC:\ -y -x!xampp\tomcat -x!xampp\perl | Out-Null
Set-Location C:\xampp
Copy-Item mysql\data C:\fresh -Recurse
if ($Ini) { (Get-Content mysql\bin\my.ini) -replace '^\[mysqld\]\s*$', "[mysqld]`r`n$($Ini.Replace(';', "`r`n"))" | Set-Content mysql\bin\my.ini }
$results = @(); $log = ''
$end = (Get-Date).AddMinutes(14)
while ((Get-Date) -lt $end -and $results.Count -lt 25) {
    Remove-Item mysql\data -Recurse -Force; Copy-Item C:\fresh mysql\data -Recurse
    $p = Start-Process C:\xampp\mysql\bin\mysqld.exe '--defaults-file=C:\xampp\mysql\bin\my.ini', '--standalone' -WorkingDirectory C:\xampp -WindowStyle Hidden -PassThru
    Start-Sleep 5
    $job = Start-Process C:\xampp\php\php.exe "$PSScriptRoot\stress.php" -RedirectStandardOutput C:\out.txt -PassThru -WindowStyle Hidden
    if (-not $job.WaitForExit(45000)) { $job.Kill(); $out = 'HANG' } else { $out = (Get-Content C:\out.txt -Raw) }
    Start-Sleep 3
    if ($p.HasExited) { $out += " [mysqld exited $('0x{0:X}' -f $p.ExitCode)]"; }
    if ($out -ne 'fine' -and -not $log) { $log = (Get-Content mysql\data\mysql_error.log -Tail 25 -ErrorAction SilentlyContinue) -join ' | ' }
    $results += $out
    Get-Process mysqld -ErrorAction SilentlyContinue | Stop-Process -Force; Start-Sleep 1
}
$events = (Get-WinEvent -FilterHashtable @{ LogName = 'Application'; ProviderName = 'Application Error' } -MaxEvents 3 -ErrorAction SilentlyContinue | ForEach-Object { $_.Message -replace '\s+', ' ' }) -join ' || '
$summary = ($results | Group-Object | ForEach-Object { "$($_.Count)x $($_.Name)" }) -join ' ; '
$summary = $summary.Substring(0, [Math]::Min(900, $summary.Length))
Write-Host "::notice title=$([Environment]::OSVersion.Version.Build) [$Ini]::$summary || LOG $($log.Substring(0, [Math]::Min(1800, $log.Length))) || EVENTS $($events.Substring(0, [Math]::Min(1200, $events.Length)))"
