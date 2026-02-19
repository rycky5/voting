$src = 'C:\Users\Rycky\drupal_project\drupal-10.6.3\core'
$dst = 'C:\Users\Rycky\drupal_project\web\core'


Write-Host 'Copiando scaffold files...'
foreach ($f in @('index.php','update.php','.htaccess','.ht.router.php','robots.txt','web.config')) {
    $srcFile = Join-Path $src $f
    $dstFile = Join-Path $web $f
    if (Test-Path $srcFile) {
        Copy-Item $srcFile $dstFile -Force
        Write-Host "  Copiado: $f"
    }
}

Write-Host 'Copiando sites/, themes/, profiles/...'
Copy-Item "$src\sites" "$web\sites" -Recurse -Force
Copy-Item "$src\themes" "$web\themes" -Recurse -Force -ErrorAction SilentlyContinue
Copy-Item "$src\profiles" "$web\profiles" -Recurse -Force -ErrorAction SilentlyContinue

Write-Host ''
Write-Host '=== VERIFICANDO ==='
Write-Host "web/core/index.php: $(Test-Path "$web\core\index.php")"
Write-Host "web/index.php:      $(Test-Path "$web\index.php")"
Write-Host "web/.htaccess:      $(Test-Path "$web\.htaccess")"
Write-Host 'Concluido!'
