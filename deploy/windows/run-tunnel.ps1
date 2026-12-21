# Sahifa botdan ma'lumot olishi uchun: api.php ni yoqadi va Cloudflare tunneli orqali internetga ochadi.
# run-bot.ps1 o'zi ishga tushiradi. Tunnel manzili har safar yangi bo'ladi, u data\api-url.txt ga yoziladi,
# bot uni ochiq jadvalga qo'shadi va sahifa o'sha yerdan topadi.
# cloudflared: https://github.com/cloudflare/cloudflared/releases -> data\bin\cloudflared.exe

$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
Set-Location $root
$cloudflared = Join-Path $root 'data\bin\cloudflared.exe'
$urlFile     = Join-Path $root 'data\api-url.txt'
$log         = Join-Path $root 'data\tunnel.log'
$local       = 'http://127.0.0.1:8787'
Remove-Item $urlFile -ErrorAction SilentlyContinue
if (-not (Test-Path $cloudflared)) { exit }

$mutex = New-Object System.Threading.Mutex($false, 'Local\BarbershopTunnel')
$owned = $false
try { $owned = $mutex.WaitOne(0) } catch [System.Threading.AbandonedMutexException] { $owned = $true }
if (-not $owned) { exit }

$phpExe = 'C:\xampp\php\php.exe'
if (-not (Test-Path $phpExe)) { $phpExe = 'php' }

# Manzilni 1.1.1.1 dan so'raymiz. Oddiy DNS'dan juda erta so'ralsa, u "bunday manzil yo'q" deb eslab qoladi
# va shu tarmoqdagi telefonlarda ham sahifa bir muddat ochilmaydi.
function Test-Api($url) {
    $answer = & curl.exe -s -m 10 --doh-url https://1.1.1.1/dns-query $url
    return ($answer -like '*"service":"navbat"*')
}

$php = $null
$tunnel = $null
try {
    while ($true) {
        if ($null -eq $php -or $php.HasExited) {
            $php = Start-Process $phpExe -ArgumentList '-S 127.0.0.1:8787 -t docs api.php' -PassThru -NoNewWindow `
                -RedirectStandardError (Join-Path $root 'data\api.log') -RedirectStandardOutput (Join-Path $root 'data\api-out.log')
            Start-Sleep -Seconds 1
        }

        $tunnel = Start-Process $cloudflared -ArgumentList "tunnel --no-autoupdate --url $local" -PassThru -NoNewWindow `
            -RedirectStandardError $log -RedirectStandardOutput (Join-Path $root 'data\tunnel-out.log')

        # Manzil chiqishini va ishlashini kutamiz
        $url = $null
        $ready = $false
        for ($i = 0; $i -lt 30 -and -not $ready -and -not $tunnel.HasExited; $i++) {
            Start-Sleep -Seconds 2
            if ($null -eq $url) {
                $found = Select-String -Path $log -Pattern 'https://[a-z0-9]+(-[a-z0-9]+)+\.trycloudflare\.com' -ErrorAction SilentlyContinue | Select-Object -First 1
                if ($found) { $url = $found.Matches[0].Value }
            } else {
                $ready = Test-Api $url
            }
        }

        if ($ready) {
            [System.IO.File]::WriteAllText($urlFile, $url)
            $fails = 0
            while ($fails -lt 3 -and -not $tunnel.HasExited -and -not $php.HasExited) {
                Start-Sleep -Seconds 30
                if (Test-Api $url) { $fails = 0 } else { $fails++ }
            }
        }

        # Tunnel uzildi yoki ochilmadi: sahifa ochiq jadvalga o'tadi, biz qaytadan urinamiz
        Remove-Item $urlFile -ErrorAction SilentlyContinue
        if (-not $tunnel.HasExited) { $tunnel.Kill() }
        Start-Sleep -Seconds 30
    }
} finally {
    Remove-Item $urlFile -ErrorAction SilentlyContinue
    foreach ($process in $tunnel, $php) { if ($process -and -not $process.HasExited) { $process.Kill() } }
    $mutex.ReleaseMutex()
}
