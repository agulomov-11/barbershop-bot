# Botni Windows kompyuterda doimiy ishlatadi:
#  - bot to'xtab qolsa, 5 soniyadan keyin qayta yoqadi
#  - ishlab turganda kompyuterni uyquga ketkazmaydi (Windows sozlamalari o'zgarmaydi)
#  - ikki marta ochilsa, ikkinchisi ishga tushmaydi
# To'xtatish: oynani yoping yoki Ctrl + C

$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location $root
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$Host.UI.RawUI.WindowTitle = 'Barbershop bot - YOPMANG'

if (Test-Path 'data\serverda.txt') {
    Write-Host 'Bot serverda ishlayapti. Shu kompyuterda qayta yoqish uchun avval serverdagisini toxtating va data\serverda.txt ni ochiring.'
    Start-Sleep -Seconds 10
    exit
}

$mutex = New-Object System.Threading.Mutex($false, 'Local\BarbershopTelegramBot')
$owned = $false
try { $owned = $mutex.WaitOne(0) } catch [System.Threading.AbandonedMutexException] { $owned = $true }
if (-not $owned) {
    Write-Host 'Bot allaqachon ishlab turibdi.'
    Start-Sleep -Seconds 5
    exit
}

$php = 'C:\xampp\php\php.exe'
if (-not (Test-Path $php)) { $php = 'php' }

$power = Add-Type -Name Power -Namespace Bot -PassThru -MemberDefinition @'
[System.Runtime.InteropServices.DllImport("kernel32.dll")]
public static extern uint SetThreadExecutionState(uint flags);
'@
# ES_CONTINUOUS + ES_SYSTEM_REQUIRED: ekran o'chadi, lekin kompyuter uxlamaydi
[void]$power::SetThreadExecutionState([uint32]2147483649)

# Sahifa uchun tunnel (data\bin\cloudflared.exe bo'lsa ishlaydi), shu oyna yopilsa u ham to'xtaydi
Start-Process powershell -NoNewWindow -ArgumentList "-NoProfile -ExecutionPolicy Bypass -File `"$PSScriptRoot\run-tunnel.ps1`""

try {
    while ($true) {
        & $php bot.php
        Write-Host "Bot to'xtadi, 5 soniyadan keyin qayta yoqiladi..."
        Start-Sleep -Seconds 5
    }
} finally {
    [void]$power::SetThreadExecutionState([uint32]2147483648)
    $mutex.ReleaseMutex()
}
