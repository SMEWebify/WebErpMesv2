<#
.SYNOPSIS
    Met à jour une instance WebErpMesv2 sous Windows (Apache mod_php, worker NSSM).

.DESCRIPTION
    Reprend la procédure « Procédure de déploiement sur une instance en production »
    du CLAUDE.md : maintenance, sauvegarde, git pull, composer, build du front,
    relecture du SQL des migrations, migration, caches (jamais route:cache),
    redémarrage du worker, vérification du worker, fin de maintenance.

    En cas d'échec après la mise en maintenance, le site RESTE en maintenance :
    le script affiche l'étape en cause, la fin du journal et le retour arrière.

    Le script est lu en entier par PowerShell avant de s'exécuter : le git pull
    qui le réécrit en cours de route ne gêne pas, il peut être lancé depuis le dépôt.

    Fichier enregistré en UTF-8 AVEC BOM : sans BOM, Windows PowerShell 5.1 le lit
    en ANSI et les accents des messages sont abîmés.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File C:\laravel\nestprod-instances-erp\demo-erp\scripts\deploy.ps1 -QueueService DemoErpQueue

.EXAMPLE
    .\scripts\deploy.ps1 -QueueService DemoErpQueue -NoNpm
    Sans npm ci / build (aucun changement du front).
#>
[CmdletBinding()]
param(
    # Nom du service NSSM du worker de queue (DemoErpQueue…).
    [Parameter(Mandatory = $true)]
    [string]$QueueService,

    # Racine de l'instance. Par défaut : le dépôt qui contient ce script.
    [string]$AppDir = '',

    [string]$Php = 'C:\php-8.4\php.exe',
    [string]$Composer = 'C:\composer\composer.phar',

    # Journal du worker (sortie NSSM), relativement à AppDir.
    [string]$QueueLog = 'storage\logs\queue-worker.log',

    # Secondes d'attente du worker après queue:restart.
    [int]$QueueWaitSeconds = 30,

    [switch]$NoComposer,
    [switch]$NoNpm,
    [switch]$NoMigrate,

    # Applique les migrations sans demander de confirmation après le --pretend.
    [switch]$Yes
)

$ErrorActionPreference = 'Stop'
# $PSScriptRoot est vide dans les valeurs par défaut des paramètres sous PowerShell 5.1.
if (-not $AppDir) { $AppDir = Split-Path -Parent $PSScriptRoot }
$script:Step = 'préparation'
$script:Down = $false
$script:BackupDone = $false
$script:Migrated = $false
$script:Before = $null
$script:WorkerStopped = $false

function Write-Step([string]$Label) {
    $script:Step = $Label
    Write-Host ''
    Write-Host "== $Label" -ForegroundColor Cyan
}

function Write-Ok([string]$Text) {
    Write-Host "OK $Text" -ForegroundColor Green
}

# Lance une commande native et lève une erreur si son code de sortie n'est pas 0.
# Pas de 2>&1 : sous PowerShell 5.1, la sortie d'erreur redirigée devient une
# erreur PowerShell même quand la commande réussit.
function Invoke-Native([string]$Label, [scriptblock]$Command) {
    Write-Step $Label
    $global:LASTEXITCODE = 0
    & $Command
    if ($LASTEXITCODE -ne 0) {
        throw "« $Label » a renvoyé le code $LASTEXITCODE"
    }
}

function Show-LogTail([string]$Path, [int]$Lines = 20) {
    if ($Path -and (Test-Path $Path)) {
        Write-Host "--- Fin de $Path" -ForegroundColor DarkGray
        Get-Content $Path -Tail $Lines | Out-Host
    }
}

function Get-LatestLaravelLog {
    Get-ChildItem (Join-Path $AppDir 'storage\logs') -Filter 'laravel*.log' -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending |
        Select-Object -First 1 -ExpandProperty FullName
}

try {
    # ── Vérifications : rien n'est touché tant qu'elles ne passent pas ────────
    Write-Step 'Vérifications'
    if (-not (Test-Path (Join-Path $AppDir 'artisan'))) { throw "Pas d'instance Laravel dans $AppDir" }
    if (-not (Test-Path $Php)) { throw "PHP introuvable : $Php" }
    if (-not $NoComposer -and -not (Test-Path $Composer)) { throw "composer.phar introuvable : $Composer" }
    if (-not (Get-Command git -ErrorAction SilentlyContinue)) { throw 'git introuvable dans le PATH' }
    if (-not $NoNpm -and -not (Get-Command npm -ErrorAction SilentlyContinue)) {
        throw 'npm introuvable : installer Node 22 LTS (ou relancer avec -NoNpm)'
    }
    $service = Get-Service -Name $QueueService -ErrorAction SilentlyContinue
    if (-not $service) { throw "Service Windows introuvable : $QueueService" }

    Set-Location $AppDir
    [Environment]::CurrentDirectory = $AppDir

    $dirty = git status --porcelain --untracked-files=no
    if ($dirty) {
        Write-Host $($dirty -join "`n") -ForegroundColor Yellow
        throw 'Des fichiers suivis sont modifiés sur le serveur : les ranger (git stash) avant de déployer'
    }

    $script:Before = (git rev-parse --short HEAD).Trim()
    Write-Ok "Instance : $AppDir"
    Write-Ok "Version actuelle : $(git log -1 --oneline)"
    Write-Ok "PHP : $(& $Php -r 'echo PHP_VERSION;')"

    # ── Maintenance AVANT le pull : artisan tourne encore sur l'ancien code ──
    Invoke-Native 'Mise en maintenance' { & $Php artisan down }
    $script:Down = $true

    Invoke-Native 'Sauvegarde (base + storage)' { & $Php artisan backup:run }
    $script:BackupDone = $true

    Invoke-Native 'Récupération du code' { git pull --ff-only }
    $after = (git rev-parse --short HEAD).Trim()
    if ($after -eq $script:Before) {
        Write-Host 'Aucun nouveau commit : on refait quand même dépendances et caches.' -ForegroundColor Yellow
    }
    Write-Ok "Nouvelle version : $(git log -1 --oneline)"

    if (-not $NoComposer) {
        # Le worker relit bootstrap\cache : arrêté pendant composer, sinon Windows
        # refuse de remplacer packages.php (« Accès refusé », code 5). Relancé plus bas.
        $service.Refresh()
        if ($service.Status -ne 'Stopped') {
            Write-Step "Arrêt du worker $QueueService"
            Stop-Service -Name $QueueService
            $service.WaitForStatus('Stopped', [TimeSpan]::FromSeconds(30))
            $script:WorkerStopped = $true
            Write-Ok "Worker $QueueService arrêté"
        }

        # ext-ldap absente du php.ini de production : le paquet LDAP n'est utilisé
        # que par ldap:import-users, la contrainte est ignorée.
        # --no-scripts : le post-autoload-dump (vidage des caches compilés, package:discover)
        # est refait ci-dessous, avec plusieurs essais.
        Invoke-Native 'Dépendances PHP (composer)' {
            & $Php $Composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --ignore-platform-req=ext-ldap
        }

        # Un lecteur passager (planificateur, antivirus) peut encore tenir un fichier
        # de bootstrap\cache : on réessaie avant d'abandonner.
        Write-Step 'Découverte des paquets (package:discover)'
        $cacheFiles = 'packages.php', 'services.php', 'config.php' | ForEach-Object { Join-Path $AppDir "bootstrap\cache\$_" }
        $discovered = $false
        for ($attempt = 1; $attempt -le 5 -and -not $discovered; $attempt++) {
            if ($attempt -gt 1) {
                Write-Host "Nouvel essai ($attempt/5) dans 3 s..." -ForegroundColor Yellow
                Start-Sleep -Seconds 3
            }
            try {
                $cacheFiles | Where-Object { Test-Path $_ } | Remove-Item -Force -ErrorAction Stop
            }
            catch {
                Write-Host "Fichier de cache verrouillé : $($_.Exception.Message)" -ForegroundColor Yellow
                continue
            }
            $global:LASTEXITCODE = 0
            & $Php artisan package:discover --ansi
            $discovered = ($LASTEXITCODE -eq 0)
        }
        if (-not $discovered) {
            throw 'package:discover a échoué 5 fois : un processus garde bootstrap\cache ouvert (Apache, antivirus, tâche planifiée ?)'
        }
        Write-Ok 'Paquets découverts'
    }

    if (-not $NoNpm) {
        Invoke-Native 'Dépendances du front (npm ci)' { npm ci --no-audit --no-fund }
        Invoke-Native 'Compilation du front (npm run build)' { npm run build }
        if (-not (Test-Path 'public\build\manifest.json')) { throw 'public\build\manifest.json absent après le build' }
    }

    if (-not $NoMigrate) {
        Write-Step 'Migrations : SQL à relire'
        $global:LASTEXITCODE = 0
        $pretend = & $Php artisan migrate --pretend --force
        $pretend | Out-Host
        if ($LASTEXITCODE -ne 0) { throw "migrate --pretend a renvoyé le code $LASTEXITCODE" }

        if (($pretend -join "`n") -match 'Nothing to migrate') {
            Write-Ok 'Aucune migration à appliquer'
        }
        else {
            if (-not $Yes) {
                $answer = Read-Host 'Appliquer ces migrations ? (o/N, N = le site reste en maintenance)'
                if ($answer -notmatch '^(o|oui|y|yes)$') { throw 'Migrations refusées après relecture du SQL' }
            }
            $script:Step = 'migration'
            $script:Migrated = $true
            Invoke-Native 'Migration' { & $Php artisan migrate --force }
        }
    }

    # Jamais route:cache : casse la localisation mcamara (routes figées sur une langue).
    Invoke-Native 'Vidage des caches' { & $Php artisan optimize:clear }
    Invoke-Native 'Cache de configuration' { & $Php artisan config:cache }
    Invoke-Native 'Cache des vues' { & $Php artisan view:cache }

    Invoke-Native 'Redémarrage du worker (queue:restart)' { & $Php artisan queue:restart }
    if ($script:WorkerStopped) {
        Start-Service -Name $QueueService
        $script:WorkerStopped = $false
    }

    # Le worker s'arrête au prochain tour de boucle, NSSM le relance. Un service
    # « Paused » veut dire que NSSM freine les relances : le worker plante au démarrage.
    Write-Step "Attente du worker $QueueService"
    $deadline = (Get-Date).AddSeconds($QueueWaitSeconds)
    do {
        Start-Sleep -Seconds 5
        $service.Refresh()
    } while ($service.Status -ne 'Running' -and (Get-Date) -lt $deadline)
    if ($service.Status -ne 'Running') {
        Show-LogTail (Join-Path $AppDir $QueueLog)
        throw "Le worker $QueueService est « $($service.Status) » après $QueueWaitSeconds s"
    }
    Write-Ok "Worker $QueueService en marche"

    Invoke-Native 'Fin de maintenance' { & $Php artisan up }
    $script:Down = $false

    Write-Host ''
    Write-Host "Déploiement terminé : $($script:Before) -> $after" -ForegroundColor Green
    Write-Host 'OPcache : attendre 1 minute, puis tester avec Ctrl+F5.'
    exit 0
}
catch {
    Write-Host ''
    Write-Host "ECHEC pendant : $($script:Step)" -ForegroundColor Red
    Write-Host $_.Exception.Message -ForegroundColor Red

    if (-not $script:Down) {
        Write-Host "Le site n'a pas été mis en maintenance : rien n'a été touché." -ForegroundColor Yellow
        exit 1
    }

    Show-LogTail (Get-LatestLaravelLog)

    Write-Host ''
    Write-Host 'Le site RESTE EN MAINTENANCE.' -ForegroundColor Yellow
    Write-Host "Remettre en ligne si l'instance est cohérente :"
    Write-Host "  cd $AppDir ; & '$Php' artisan up"
    if ($script:WorkerStopped) {
        Write-Host "Le worker $QueueService a été arrêté par le script ; le relancer après remise en ligne :" -ForegroundColor Yellow
        Write-Host "  Start-Service $QueueService"
    }
    if ($script:Before) {
        Write-Host 'Revenir à la version précédente :'
        Write-Host "  git checkout $($script:Before)"
        if (-not $NoComposer) {
            Write-Host "  & '$Php' '$Composer' install --no-dev --optimize-autoloader --no-interaction --ignore-platform-req=ext-ldap"
        }
        Write-Host "  & '$Php' artisan optimize:clear ; & '$Php' artisan config:cache ; & '$Php' artisan view:cache"
        if (-not $NoNpm) { Write-Host '  npm ci ; npm run build' }
    }
    if ($script:Migrated) {
        Write-Host "Une migration a été lancée : la base a peut-être changé. Sauvegarde d'avant : & '$Php' artisan backup:list" -ForegroundColor Yellow
    }
    elseif ($script:BackupDone) {
        Write-Host "Base non migrée. Sauvegarde faite avant l'échec : & '$Php' artisan backup:list"
    }
    exit 1
}
