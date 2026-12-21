# Windows'ga kirganda bot avtomatik yoqilishi uchun Startup papkasiga yorliq qo'shadi.
# Bekor qilish: Win + R -> shell:startup -> "Barbershop bot" yorlig'ini o'chiring.
$root = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$link = Join-Path ([Environment]::GetFolderPath('Startup')) 'Barbershop bot.lnk'

$shortcut = (New-Object -ComObject WScript.Shell).CreateShortcut($link)
$shortcut.TargetPath = Join-Path $root 'start-bot.bat'
$shortcut.WorkingDirectory = $root
$shortcut.WindowStyle = 7   # kichraytirilgan oyna
$shortcut.Save()
Write-Host "Tayyor: $link"
