# One-off generator: turns the real app icon (app/icon/preview.png) into every asset size
# the WinUI template's Assets folder expects, replacing the placeholder purple-square icons,
# plus the two tray icons (idle / active-with-green-dot), ported from the PS1 tray's
# New-TrayIcon so the WinUI tray icon looks identical once step 5 wires it up.
param(
    [string]$Source = (Join-Path $PSScriptRoot '..\..\app\icon\preview.png'),
    [string]$AssetsDir = (Join-Path $PSScriptRoot 'Termtime.Tray\Assets')
)

Add-Type -AssemblyName System.Drawing

function Resize-Png([string]$SourcePath, [int]$Width, [int]$Height, [string]$OutPath) {
    $src = [System.Drawing.Image]::FromFile($SourcePath)
    $bmp = New-Object System.Drawing.Bitmap $Width, $Height
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = 'AntiAlias'
    $g.InterpolationMode = 'HighQualityBicubic'
    $g.PixelOffsetMode = 'HighQuality'
    $g.DrawImage($src, 0, 0, $Width, $Height)
    $g.Dispose()
    $bmp.Save($OutPath, [System.Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
    $src.Dispose()
}

function Save-Ico([string[]]$PngPaths, [string]$OutPath) {
    # ICO = 6-byte header + one 16-byte directory entry per frame + each frame's raw PNG bytes.
    # Windows Vista+ accepts PNG-compressed frames inside an ICO, so no bitmap re-encoding is needed.
    # Each ReadAllBytes call must stay its own array-of-bytes element; piping byte[] through
    # ForEach-Object flattens every frame's bytes onto one pipeline, so build the array by index.
    $count = $PngPaths.Count
    $pngBytes = New-Object 'object[]' $count
    for ($i = 0; $i -lt $count; $i++) { $pngBytes[$i] = [System.IO.File]::ReadAllBytes($PngPaths[$i]) }
    $ms = New-Object System.IO.MemoryStream
    $w = New-Object System.IO.BinaryWriter($ms)
    $w.Write([uint16]0); $w.Write([uint16]1); $w.Write([uint16]$count)
    $offset = 6 + 16 * $count
    for ($i = 0; $i -lt $count; $i++) {
        $img = [System.Drawing.Image]::FromFile($PngPaths[$i])
        $size = $img.Width  # square frames only
        $img.Dispose()
        $w.Write([byte]($(if ($size -ge 256) { 0 } else { $size })))
        $w.Write([byte]($(if ($size -ge 256) { 0 } else { $size })))
        $w.Write([byte]0); $w.Write([byte]0)       # color palette / reserved
        $w.Write([uint16]1); $w.Write([uint16]32)  # color planes / bits per pixel
        $w.Write([uint32]$pngBytes[$i].Length)
        $w.Write([uint32]$offset)
        $offset += $pngBytes[$i].Length
    }
    foreach ($b in $pngBytes) { $w.Write($b) }
    $w.Flush()
    [System.IO.File]::WriteAllBytes($OutPath, $ms.ToArray())
    $w.Dispose(); $ms.Dispose()
}

function New-TrayFrame([string]$SourcePath, [int]$Size, [bool]$Active, [string]$OutPath) {
    # Ports the PS1 tray's New-TrayIcon: draw the app icon, then overlay a white-ringed
    # green dot in the bottom-right corner while time is being recorded.
    $src = [System.Drawing.Image]::FromFile($SourcePath)
    $bmp = New-Object System.Drawing.Bitmap $Size, $Size
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = 'AntiAlias'
    $g.InterpolationMode = 'HighQualityBicubic'
    $g.DrawImage($src, 0, 0, $Size, $Size)
    if ($Active) {
        $scale = $Size / 32.0
        $ring = New-Object System.Drawing.RectangleF (17 * $scale), (17 * $scale), (14 * $scale), (14 * $scale)
        $dot = New-Object System.Drawing.RectangleF (19 * $scale), (19 * $scale), (10 * $scale), (10 * $scale)
        $g.FillEllipse([System.Drawing.Brushes]::White, $ring)
        $g.FillEllipse((New-Object System.Drawing.SolidBrush ([System.Drawing.Color]::FromArgb(52, 208, 138))), $dot)
    }
    $g.Dispose()
    $bmp.Save($OutPath, [System.Drawing.Imaging.ImageFormat]::Png)
    $bmp.Dispose()
    $src.Dispose()
}

if (-not (Test-Path $Source)) { throw "Source icon not found: $Source" }
$tmp = Join-Path ([System.IO.Path]::GetTempPath()) "termtime-icons-$([guid]::NewGuid())"
New-Item -ItemType Directory -Path $tmp | Out-Null

try {
    # Template PNG assets, replacing the placeholder purple-square WinUI logos.
    Resize-Png $Source 48 48 (Join-Path $AssetsDir 'LockScreenLogo.scale-200.png')
    Resize-Png $Source 300 300 (Join-Path $AssetsDir 'Square150x150Logo.scale-200.png')
    Resize-Png $Source 88 88 (Join-Path $AssetsDir 'Square44x44Logo.scale-200.png')
    Resize-Png $Source 24 24 (Join-Path $AssetsDir 'Square44x44Logo.targetsize-24_altform-unplated.png')
    Resize-Png $Source 48 48 (Join-Path $AssetsDir 'Square44x44Logo.targetsize-48_altform-lightunplated.png')
    Resize-Png $Source 50 50 (Join-Path $AssetsDir 'StoreLogo.png')

    # SplashScreen: center the icon on Termtime's dark tray background rather than stretching it.
    $splashSrc = [System.Drawing.Image]::FromFile($Source)
    $splash = New-Object System.Drawing.Bitmap 1240, 600
    $gs = [System.Drawing.Graphics]::FromImage($splash)
    $gs.SmoothingMode = 'AntiAlias'
    $gs.InterpolationMode = 'HighQualityBicubic'
    $gs.Clear([System.Drawing.Color]::FromArgb(30, 34, 44))
    $gs.DrawImage($splashSrc, 520, 70, 200, 200)
    $gs.Dispose(); $splashSrc.Dispose()
    $splash.Save((Join-Path $AssetsDir 'SplashScreen.scale-200.png'), [System.Drawing.Imaging.ImageFormat]::Png)
    $splash.Dispose()

    # AppIcon.ico: multi-resolution window/taskbar icon.
    $icoSizes = 16, 32, 48, 256
    $icoFrames = $icoSizes | ForEach-Object {
        $p = Join-Path $tmp "appicon-$_.png"
        Resize-Png $Source $_ $_ $p
        $p
    }
    Save-Ico $icoFrames (Join-Path $AssetsDir 'AppIcon.ico')

    # Tray icons: idle (plain) and active (green "recording" dot), 16/32px frames each,
    # for H.NotifyIcon.WinUI's TaskbarIcon.IconSource.
    foreach ($variant in @('Idle', 'Active')) {
        $active = $variant -eq 'Active'
        $frames = @()
        foreach ($sz in 16, 32) {
            $p = Join-Path $tmp "tray-$variant-$sz.png"
            New-TrayFrame $Source $sz $active $p
            $frames += $p
        }
        Save-Ico $frames (Join-Path $AssetsDir "Tray$variant.ico")
    }

    Write-Host "Wrote icons to $AssetsDir"
}
finally {
    Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue
}
