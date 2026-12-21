param([string]$Proyecto = "C:\xampp\htdocs\almacen-farmacia")
$ErrorActionPreference = 'Stop'
$archivos = @('public/inventarios_fisico.php','public/inventarios_virtual.php','app/views/inventarios/reporte_colaborativo.php')
$anterior = 'Karime Monserrat P' + [char]0x00E9 + 'rez Farf' + [char]0x00E1 + 'n'
$nuevo = 'Karyme Monserrat P' + [char]0x00E9 + 'rez Farf' + [char]0x00E1 + 'n'
$utf8 = New-Object System.Text.UTF8Encoding($false, $true)
$plan = @()
foreach ($archivo in $archivos) {
    $ruta = Join-Path $Proyecto $archivo
    if (-not (Test-Path -LiteralPath $ruta -PathType Leaf)) { throw "No existe: $ruta" }
    $texto = $utf8.GetString([IO.File]::ReadAllBytes($ruta))
    if ($texto.Contains($anterior)) {
        $plan += [pscustomobject]@{ Ruta=$ruta; Archivo=$archivo; Texto=$texto.Replace($anterior,$nuevo) }
    } elseif ($texto.Contains($nuevo)) { Write-Host "Ya corregido: $archivo" }
    else { throw "No se encontro el nombre esperado en $archivo. No se aplicaron cambios." }
}
foreach ($cambio in $plan) {
    [IO.File]::WriteAllBytes($cambio.Ruta, $utf8.GetBytes($cambio.Texto))
    Write-Host "Corregido: $($cambio.Archivo)"
}
Write-Host 'Correccion terminada. Revisa git diff antes de confirmar.'
