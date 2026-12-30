# Run from the fork root through docker/ports.php search temp <vanilla|theme|re> --.
param([Parameter(Mandatory)][ValidateSet('1.0.1','1.0.2','1.0.3')][string]$From)
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true

$project = $env:OCN_PROJECT
$profile = $env:OCN_TARGET
if ($env:OCN_COMPONENT -ne 'search' -or $project -notmatch '^ocn-search-243[3-8]0-[a-f0-9]+$' -or
    $env:OCN_HTTP_PORT -notmatch '^243[3-8]0$' -or $profile -notin 'vanilla','theme','re') {
    throw 'Run this test under the Search temporary port lock'
}
$compose = 'ocn/re/install-test/compose.yml'
$stand = "ocn/re/build/$project"
$label = "label=com.docker.compose.project=$project"
$fixtures = 'ocn/search/dist/acceptance-1.0.3'
$source = "$fixtures/$From/ocn_search.ocmod.zip"
$updater = "$fixtures/ocn_updater.ocmod.zip"
$target = 'ocn/search/dist/1.0.3/ocn_search.ocmod.zip'
if ($From -eq '1.0.3') {
    $source = $target
    $target = 'ocn/search/dist/1.1.0/ocn_search.ocmod.zip'
}
$re = 'ocn/re/dist/opencart-4.1.0.4.RE3.zip'
$theme = 'ocn/theme/dist/ocn_theme_ai_simple.ocmod.zip'
$language = 'ocn/language/dist/ocn_language_russian.ocmod.zip'
if ((Test-Path -LiteralPath $stand) -or (docker ps -aq --filter $label) -or
    (docker network ls -q --filter $label) -or (docker volume ls -q --filter $label)) {
    throw "Project already exists: $project"
}
foreach ($file in $source,$target,$updater) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) { throw "Missing archive: $file" }
}

try {
    $install = @("--name=$project","--port=$env:OCN_HTTP_PORT",'--keep','--php=8.4.29','--db=mariadb:11.4',
        '--no-seo-url')
    if ($profile -eq 're') {
        $install += @($re,'--copy=none','--install=none','--language=ru-ru')
    } else {
        $install += @('--vanilla',"--package=$updater","--package=$source","--package=$language")
        if ($profile -eq 'theme') {
            $install += @("--theme-zip=$theme",'--theme-code=ai_simple')
        }
    }
    Write-Output "$project $profile $From http://localhost:$env:OCN_HTTP_PORT/"
    php -d extension=zip ocn/re/install-test.php @install
    node ocn/search/tests/update.cjs $From
} finally {
    docker compose -p $project -f $compose down -v
    if ((docker ps -aq --filter $label) -or (docker network ls -q --filter $label) -or
        (docker volume ls -q --filter $label)) { throw "Resources remain: $project" }
    if (Test-Path -LiteralPath $stand) {
        $parent = (Resolve-Path -LiteralPath 'ocn/re/build').Path
        $directory = Get-Item -LiteralPath $stand
        if ($directory.FullName -ne (Join-Path $parent $project) -or $directory.LinkType) {
            throw "Unexpected test directory: $($directory.FullName)"
        }
        Remove-Item -LiteralPath $directory.FullName -Recurse -Force
    }
    Write-Output "Cleaned $project"
}
