# Local development server with enough room for 10 MB image uploads.
$projectRoot = $PSScriptRoot
$router = Join-Path $projectRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
Push-Location (Join-Path $projectRoot 'public')
try {
    & php -d upload_max_filesize=10M -d post_max_size=12M -S 127.0.0.1:8000 -t . $router
} finally {
    Pop-Location
}
