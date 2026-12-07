#!/usr/bin/env bash

# ==============================================================================
# Script de mise à jour d'ORéOF v2 pour l'environnement de production
# ==============================================================================
# Usage :
#   ./update.sh [options]
#
# Options :
#   --assets, -a         Forcer la recompilation des assets avec Vite (npm run build)
#   --no-assets          Ignorer la compilation des assets Vite
#   --migrations, -m     Exécuter les migrations Doctrine (inactif par défaut)
#   --no-migrations      Ne pas exécuter les migrations Doctrine
#   --no-pull            Ne pas effectuer de 'git pull'
#   --branch=<nom>, -b   Spécifier la branche Git (défaut : v2)
#   --user=<nom>, -u     Utilisateur propriétaire des fichiers (défaut : auto-détecté ou www-data, jamais root)
#   --group=<nom>, -g    Groupe propriétaire des fichiers (défaut : groupe web, ex: www-data)
#   --help, -h           Afficher cette aide
# ==============================================================================

set -o pipefail

# Définir un umask garantissant les droits en écriture pour le groupe (0002 -> 775 / 664)
umask 0002

# Couleurs pour l'affichage
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
BOLD='\033[1m'
NC='\033[0m' # No Color

log_info()    { echo -e "${BLUE}${BOLD}==>${NC} ${BLUE}$1${NC}"; }
log_success() { echo -e "${GREEN}${BOLD}✔${NC} ${GREEN}$1${NC}"; }
log_warn()    { echo -e "${YELLOW}${BOLD}⚠${NC} ${YELLOW}$1${NC}"; }
log_error()   { echo -e "${RED}${BOLD}✖${NC} ${RED}$1${NC}"; }

# --- 1. Paramètres par défaut & Parsing des arguments ---
BRANCH="${BRANCH:-v2}"
BUILD_ASSETS=""      # auto-détecté si vide
RUN_MIGRATIONS=false # inactif par défaut, activable avec --migrations ou -m
DO_GIT_PULL=true
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
APP_USER="${APP_USER:-}"
APP_GROUP="${APP_GROUP:-}"

show_help() {
    cat <<EOF
Utilisation : $(basename "$0") [OPTIONS]

Options :
  -a, --assets          Forcer la compilation des assets Vite (npm ci/install + npm run build)
  --no-assets           Ignorer systématiquement la compilation des assets
  -m, --migrations      Exécuter les migrations Doctrine (inactif par défaut)
  --no-migrations       Ne pas exécuter les migrations Doctrine
  --no-pull             Ne pas exécuter git pull
  -b, --branch=<nom>    Branche cible pour git pull (défaut: v2)
  -u, --user=<nom>      Utilisateur propriétaire des fichiers (défaut: auto-détecté ou www-data, jamais root)
  -g, --group=<nom>     Groupe propriétaire des fichiers (défaut: groupe web www-data)
  -h, --help            Afficher ce message d'aide

Variables d'environnement optionnelles :
  PHP_BIN               Chemin vers le binaire PHP (défaut: php)
  COMPOSER_BIN          Chemin vers composer (défaut: composer)
  PROJECT_DIR           Chemin vers la racine du projet ORéOF
  APP_USER              Utilisateur propriétaire des fichiers (défaut: auto-détecté ou www-data)
  APP_GROUP             Groupe propriétaire des fichiers (défaut: groupe web www-data)
EOF
    exit 0
}

while [ $# -gt 0 ]; do
    case "$1" in
        --assets|-a)
            BUILD_ASSETS=true
            shift
            ;;
        --no-assets)
            BUILD_ASSETS=false
            shift
            ;;
        --migrations|-m)
            RUN_MIGRATIONS=true
            shift
            ;;
        --no-migrations)
            RUN_MIGRATIONS=false
            shift
            ;;
        --no-pull)
            DO_GIT_PULL=false
            shift
            ;;
        --branch=*)
            BRANCH="${1#*=}"
            shift
            ;;
        -b|--branch)
            BRANCH="$2"
            shift 2
            ;;
        --user=*)
            APP_USER="${1#*=}"
            shift
            ;;
        -u|--user)
            APP_USER="$2"
            shift 2
            ;;
        --group=*)
            APP_GROUP="${1#*=}"
            shift
            ;;
        -g|--group)
            APP_GROUP="$2"
            shift 2
            ;;
        --help|-h)
            show_help
            ;;
        *)
            log_warn "Option inconnue ignorée : $1"
            shift
            ;;
    esac
done

# --- 2. Détection du répertoire du projet ---
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"

if [ -n "$PROJECT_DIR" ] && [ -f "$PROJECT_DIR/composer.json" ]; then
    TARGET_DIR="$PROJECT_DIR"
elif [ -f "$SCRIPT_DIR/composer.json" ]; then
    # Le script est dans la racine du projet
    TARGET_DIR="$SCRIPT_DIR"
elif [ -d "$SCRIPT_DIR/oreof" ] && [ -f "$SCRIPT_DIR/oreof/composer.json" ]; then
    # Le script est au niveau parent d'un dossier "oreof"
    TARGET_DIR="$SCRIPT_DIR/oreof"
elif [ -d "$SCRIPT_DIR/oreofv2" ] && [ -f "$SCRIPT_DIR/oreofv2/composer.json" ]; then
    # Le script est au niveau parent d'un dossier "oreofv2"
    TARGET_DIR="$SCRIPT_DIR/oreofv2"
elif [ -d "/var/www/html/oreof" ] && [ -f "/var/www/html/oreof/composer.json" ]; then
    TARGET_DIR="/var/www/html/oreof"
elif [ -d "/var/www/html/oreofv2" ] && [ -f "/var/www/html/oreofv2/composer.json" ]; then
    TARGET_DIR="/var/www/html/oreofv2"
else
    log_error "Impossible de trouver le projet ORéOF (composer.json introuvable)."
    log_error "Veuillez définir la variable PROJECT_DIR ou placer ce script dans ou juste au-dessus du dossier de l'application."
    exit 1
fi

log_info "Répertoire du projet ciblé : $TARGET_DIR"
cd "$TARGET_DIR" || { log_error "Impossible d'accéder à $TARGET_DIR"; exit 1; }

# --- 3. Détection des utilisateurs (CLI, Web et Propriétaire cible) ---
# Utilisateur du serveur web (Ubuntu/Debian: www-data, CentOS/RHEL: nginx ou apache, macOS: _www)
HTTPD_USER="www-data"
for user_candidate in www-data nginx apache _www; do
    if id "$user_candidate" >/dev/null 2>&1; then
        HTTPD_USER="$user_candidate"
        break
    fi
done

# Détection du groupe du serveur web
HTTPD_GROUP="$HTTPD_USER"
if ! id -g "$HTTPD_GROUP" >/dev/null 2>&1 && ! getent group "$HTTPD_GROUP" >/dev/null 2>&1; then
    HTTPD_GROUP="$(id -gn "$HTTPD_USER" 2>/dev/null || echo "$HTTPD_USER")"
fi

# Détermination de l'utilisateur propriétaire de l'application (TARGET_USER) :
# RÈGLE ABSOLUE : TARGET_USER ne doit JAMAIS être 'root' pour une application web.
if [ -n "$APP_USER" ]; then
    TARGET_USER="$APP_USER"
elif [ -n "$SUDO_USER" ] && [ "$SUDO_USER" != "root" ]; then
    TARGET_USER="$SUDO_USER"
else
    # Détecter le propriétaire actuel du répertoire du projet
    DIR_OWNER="$(stat -c '%U' "$TARGET_DIR" 2>/dev/null || stat -f '%Su' "$TARGET_DIR" 2>/dev/null)"
    if [ -n "$DIR_OWNER" ] && [ "$DIR_OWNER" != "root" ] && id "$DIR_OWNER" >/dev/null 2>&1; then
        TARGET_USER="$DIR_OWNER"
    elif [ "$(id -un)" != "root" ]; then
        TARGET_USER="$(id -un)"
    else
        # Si exécuté sous root et sans autre indication, utiliser l'utilisateur web (ex: www-data)
        TARGET_USER="$HTTPD_USER"
    fi
fi

# Sécurité formelle : ne JAMAIS autoriser root comme propriétaire de l'application
if [ "$TARGET_USER" = "root" ]; then
    TARGET_USER="$HTTPD_USER"
fi

# Détermination du groupe propriétaire de l'application (TARGET_GROUP) :
if [ -n "$APP_GROUP" ]; then
    TARGET_GROUP="$APP_GROUP"
else
    TARGET_GROUP="$HTTPD_GROUP"
fi

if [ "$TARGET_GROUP" = "root" ]; then
    TARGET_GROUP="$HTTPD_GROUP"
fi

# Déterminer si sudo est nécessaire/disponible pour ajuster les permissions
SUDO_CMD=""
if [ "$(id -u)" -ne 0 ] && command -v sudo >/dev/null 2>&1; then
    SUDO_CMD="sudo"
fi

# Si exécuté en root, autoriser Composer à tourner en super-utilisateur
if [ "$(id -u)" -eq 0 ]; then
    export COMPOSER_ALLOW_SUPERUSER=1
fi

log_info "Propriétaire cible des fichiers : ${BOLD}$TARGET_USER${NC} (groupe: ${BOLD}$TARGET_GROUP${NC}, serveur web: ${BOLD}$HTTPD_USER${NC})"

# --- 4. Git Pull & Fusion intelligente des traductions de prod ---
PREV_COMMIT=$(git rev-parse HEAD 2>/dev/null || echo "")
TRANS_MERGE_DIR=""
TRANS_MERGED=true

restore_translations_on_error() {
    if [ "$TRANS_MERGED" = false ] && [ -n "$TRANS_MERGE_DIR" ] && [ -d "$TRANS_MERGE_DIR/prod" ]; then
        log_warn "Restauration des fichiers de traduction de production suite à une erreur..."
        cp -f "$TRANS_MERGE_DIR/prod/"* translations/ 2>/dev/null || true
        rm -rf "$TRANS_MERGE_DIR"
        TRANS_MERGED=true
    fi
}

merge_prod_translations() {
    if [ "$TRANS_MERGED" = true ] || [ -z "$TRANS_MERGE_DIR" ] || [ ! -d "$TRANS_MERGE_DIR/prod" ]; then
        return 0
    fi
    if [ ! -f "vendor/autoload.php" ]; then
        return 1
    fi

    log_info "Fusion des traductions modifiées en production (priorité aux valeurs de prod)..."
    $PHP_BIN -r '
        require "vendor/autoload.php";
        use Symfony\Component\Yaml\Yaml;

        $mergeDir = $argv[1];
        $prodDir  = $mergeDir . "/prod";
        $baseDir  = $mergeDir . "/base";
        $transDir = "translations";

        $flatten = static function (array $array, string $prefix = "") use (&$flatten): array {
            $result = [];
            foreach ($array as $key => $value) {
                $newKey = $prefix === "" ? (string) $key : $prefix . "." . $key;
                if (is_array($value)) {
                    $result += $flatten($value, $newKey);
                } else {
                    $result[$newKey] = $value;
                }
            }
            return $result;
        };

        $parseSafe = static function (string $file) use ($flatten): array {
            if (!is_file($file)) {
                return [];
            }
            $parsed = Yaml::parseFile($file);
            return is_array($parsed) ? $flatten($parsed) : [];
        };

        foreach (glob($prodDir . "/*.{yaml,yml}", GLOB_BRACE) ?: [] as $prodFile) {
            $fname      = basename($prodFile);
            $baseFile   = $baseDir . "/" . $fname;
            $targetFile = $transDir . "/" . $fname;

            try {
                $base   = $parseSafe($baseFile);
                $prod   = $parseSafe($prodFile);
                $remote = $parseSafe($targetFile);

                $merged = $remote;

                // Supprimer les clés retirées en prod si elles n ont pas changé côté Git
                foreach ($base as $k => $baseVal) {
                    if (!array_key_exists($k, $prod) && array_key_exists($k, $merged) && $merged[$k] === $baseVal) {
                        unset($merged[$k]);
                    }
                }

                // Appliquer les clés ajoutées ou modifiées en prod (la prod est prioritaire)
                $keptCount = 0;
                foreach ($prod as $k => $prodVal) {
                    if (!array_key_exists($k, $base) || $base[$k] !== $prodVal) {
                        $merged[$k] = $prodVal;
                        $keptCount++;
                    }
                }

                ksort($merged);
                file_put_contents($targetFile, Yaml::dump($merged, 2, 4));
                echo "  - {$fname} : {$keptCount} surcharge(s) de prod préservée(s), " . count($merged) . " clés au total.\n";
            } catch (\Throwable $e) {
                fwrite(STDERR, "  ! Avertissement sur {$fname} : " . $e->getMessage() . "\n");
            }
        }
    ' "$TRANS_MERGE_DIR" || {
        log_warn "La fusion YAML a rencontré un problème, restauration des fichiers de traduction de prod."
        cp -f "$TRANS_MERGE_DIR/prod/"* translations/ 2>/dev/null || true
    }

    rm -rf "$TRANS_MERGE_DIR"
    TRANS_MERGED=true
    log_success "Traductions de production fusionnées avec succès."
}

# Les fichiers modifiés sur le serveur ET par la mise à jour bloquent 'git pull'.
# Ceux régénérés par npm/composer sont sauvegardés puis réinitialisés ; les autres
# arrêtent le script avec un message explicite (un 'git stash' manuel ferait perdre
# les traductions de production).
prepare_local_changes_for_pull() {
    local incoming file backup_dir blocking=()
    incoming=$(git diff --name-only HEAD...FETCH_HEAD)
    backup_dir="var/update-backups/$(date +%Y%m%d_%H%M%S)"

    while IFS= read -r file; do
        grep -Fxq -- "$file" <<< "$incoming" || continue
        case "$file" in
            package.json|package-lock.json|composer.lock|symfony.lock|config/reference.php)
                mkdir -p "$backup_dir/$(dirname "$file")"
                [ ! -f "$file" ] || cp -p "$file" "$backup_dir/$file" || return 1
                git checkout HEAD -- "$file" || return 1
                log_warn "$file modifié sur le serveur : copie dans $backup_dir/, version Git rétablie."
                ;;
            *)
                blocking+=("$file")
                ;;
        esac
    done < <(git diff --name-only HEAD)

    if [ "${#blocking[@]}" -gt 0 ]; then
        log_error "Fichiers modifiés sur le serveur qui bloquent la mise à jour :"
        printf '  - %s\n' "${blocking[@]}"
        log_error "Ne pas utiliser 'git stash' ni 'git reset' : les traductions de production seraient perdues."
        log_error "Sauvegarder ces fichiers, les rétablir avec 'git checkout HEAD -- <fichier>', puis relancer ce script."
        return 1
    fi
}

trap restore_translations_on_error EXIT

if [ "$DO_GIT_PULL" = true ]; then
    # Éviter l'erreur "fatal: detected dubious ownership in repository" si l'utilisateur courant diffère du propriétaire
    git config --global --add safe.directory "$TARGET_DIR" 2>/dev/null || true

    # Les chmod de ce script ne doivent pas compter comme des modifications locales
    git config core.filemode false 2>/dev/null || true

    # Détecter les fichiers translations/*.yaml modifiés ou ajoutés localement en prod
    MODIFIED_TRANS_FILES=()
    while IFS= read -r file; do
        if [ -n "$file" ] && [ -f "$file" ]; then
            MODIFIED_TRANS_FILES+=("$file")
        fi
    done < <(
        {
            git diff --name-only -- 'translations/*.yaml' 'translations/*.yml' 2>/dev/null
            git diff --cached --name-only -- 'translations/*.yaml' 'translations/*.yml' 2>/dev/null
            git ls-files --others --exclude-standard -- 'translations/*.yaml' 'translations/*.yml' 2>/dev/null
        } | sort -u
    )

    if [ "${#MODIFIED_TRANS_FILES[@]}" -gt 0 ]; then
        log_info "Modifications locales détectées dans translations/ (${#MODIFIED_TRANS_FILES[@]} fichier(s)) -> sauvegarde avant git pull..."
        TRANS_MERGE_DIR=$(mktemp -d "${TMPDIR:-/tmp}/oreof_translations_XXXXXX")
        mkdir -p "$TRANS_MERGE_DIR/base" "$TRANS_MERGE_DIR/prod"
        TRANS_MERGED=false
        BACKUP_TS=$(date +%Y%m%d_%H%M%S)

        for trans_file in "${MODIFIED_TRANS_FILES[@]}"; do
            fname=$(basename "$trans_file")
            cp -f "$trans_file" "$TRANS_MERGE_DIR/prod/$fname"
            cp -f "$trans_file" "translations/${fname}.bak_update_${BACKUP_TS}"
            git show "HEAD:$trans_file" > "$TRANS_MERGE_DIR/base/$fname" 2>/dev/null || rm -f "$TRANS_MERGE_DIR/base/$fname"

            if git ls-files --error-unmatch "$trans_file" >/dev/null 2>&1; then
                git checkout HEAD -- "$trans_file" || { log_error "Impossible de réinitialiser $trans_file"; exit 1; }
            else
                rm -f "$trans_file"
            fi
        done
    fi

    log_info "Récupération des modifications Git (branche : $BRANCH)..."
    git fetch origin "$BRANCH" || { log_error "Échec du git fetch"; exit 1; }
    prepare_local_changes_for_pull || { log_error "Mise à jour arrêtée avant git pull."; exit 1; }
    git pull origin "$BRANCH" || { log_error "Échec du git pull"; exit 1; }
    log_success "Dépôt Git synchronisé."

    # Fusionner immédiatement si vendor/autoload.php est déjà présent
    merge_prod_translations || true
else
    log_info "Étape Git ignorée (--no-pull)."
fi

NEW_COMMIT=$(git rev-parse HEAD 2>/dev/null || echo "")

# Détection intelligente des modifications si BUILD_ASSETS n'a pas été explicitement forcé
if [ -z "$BUILD_ASSETS" ]; then
    if [ ! -f "public/build/manifest.json" ] || [ ! -f "public/build/entrypoints.json" ]; then
        log_info "Assets non trouvés dans public/build/ -> compilation automatique requise."
        BUILD_ASSETS=true
    elif [ -n "$PREV_COMMIT" ] && [ "$PREV_COMMIT" != "$NEW_COMMIT" ]; then
        # Vérifier si des fichiers front / config ont changé entre les deux commits
        if git diff --name-only "$PREV_COMMIT" "$NEW_COMMIT" 2>/dev/null | grep -E '^(assets/|templates/|package|vite\.config)' >/dev/null; then
            log_info "Changements front-end détectés dans la mise à jour -> compilation des assets requise."
            BUILD_ASSETS=true
        else
            BUILD_ASSETS=false
        fi
    else
        BUILD_ASSETS=false
    fi
fi

# --- 5. Dépendances PHP (Composer) ---
# IMPORTANT : Composer doit s'exécuter AVANT npm, car les paquets Symfony UX
# dans package.json pointent sur "file:vendor/..." (ex: @symfony/ux-turbo, ux-autocomplete).
log_info "Installation des dépendances PHP (Composer production)..."
$COMPOSER_BIN install --no-dev --prefer-dist --optimize-autoloader --no-interaction || {
    log_error "Erreur lors de composer install"
    exit 1
}
log_success "Dépendances PHP à jour."

# Si la fusion des traductions n'avait pas pu s'exécuter avant composer install (vendor absent), on la lance maintenant
merge_prod_translations || true

# --- 6. Compilation des assets front-end (Vite) ---
if [ "$BUILD_ASSETS" = true ]; then
    log_info "Compilation des assets avec Vite..."

    if command -v npm >/dev/null 2>&1; then
        if [ -f "package-lock.json" ]; then
            log_info "Installation des dépendances npm..."
            npm ci --prefer-offline 2>/dev/null || npm install --no-audit
        else
            npm install --no-audit
        fi

        log_info "Génération du build Vite (npm run build)..."
        npm run build || { log_error "Échec du build Vite"; exit 1; }
    elif command -v yarn >/dev/null 2>&1; then
        log_warn "npm non trouvé, tentative avec yarn..."
        yarn install --frozen-lockfile 2>/dev/null || yarn install
        yarn build || { log_error "Échec du build Yarn"; exit 1; }
    else
        log_error "Ni npm ni yarn n'a été trouvé. Impossible de compiler les assets Vite !"
        exit 1
    fi

    # Rétro-compatibilité print.css :
    # Vite génère public/build/print-[hash].css référencé par entrypoints.json.
    # Pour ne pas casser le manifeste Reprise tout en assurant la compatibilité
    # avec d'éventuels appels directs à /build/print.css, on COPIE (ne pas 'mv').
    if [ -d "public/build" ]; then
        print_css=$(find public/build -maxdepth 1 -name "print*.css" ! -name "print.css" 2>/dev/null | head -n 1)
        if [ -n "$print_css" ]; then
            cp "$print_css" "public/build/print.css"
            log_info "Fichier print.css copié pour rétro-compatibilité (source: $(basename "$print_css"))."
        fi
    fi

    log_success "Assets Vite générés avec succès."
else
    log_info "Compilation des assets sautée (aucun changement front détecté ou option --no-assets). Utilisez --assets pour forcer."
fi

# --- 7. Migrations de base de données ---
if [ "$RUN_MIGRATIONS" = true ]; then
    log_info "Application des migrations Doctrine..."
    $PHP_BIN bin/console doctrine:migrations:migrate --no-interaction --env=prod || {
        log_error "Erreur lors de l'exécution des migrations de base de données."
        exit 1
    }
    log_success "Base de données à jour."
else
    log_info "Migrations sautées (inactif par défaut, utilisez --migrations ou -m pour exécuter)."
fi

# --- 8. Gestion du cache Symfony (Nettoyage & Warmup) ---
log_info "Gestion du cache Symfony (prod)..."

# On nettoie et réchauffe le cache proprement via la console Symfony.
# Si le cache existant est corrompu ou verrouillé, on supprime le dossier de cache prod avant d'effectuer le warmup.
if ! $PHP_BIN bin/console cache:clear --env=prod --no-debug 2>/dev/null; then
    log_warn "cache:clear a rencontré une erreur (droits ou cache verrouillé). Nettoyage forcé de var/cache/prod..."
    rm -rf var/cache/prod
    $PHP_BIN bin/console cache:warmup --env=prod || {
        log_error "Échec de cache:warmup"
        exit 1
    }
else
    $PHP_BIN bin/console cache:warmup --env=prod 2>/dev/null || true
fi
log_success "Cache de production réchauffé."

# --- 9. Réglage robuste des droits et permissions ---
# Les erreurs serveur 500 après mise à jour sont généralement dues au fait
# que les fichiers créés en CLI ne sont pas inscriptibles par l'utilisateur du serveur web ($HTTPD_USER),
# ou ont été assignés par erreur à root.
log_info "Configuration des permissions et propriété pour $TARGET_USER:$TARGET_GROUP (web: $HTTPD_USER)..."

WRITABLE_DIRS=(
    "var"
    "var/cache"
    "var/log"
    "var/sessions"
    "translations"
    "public/uploads"
    "public/mccc-export"
    "public/temp"
    "public/versioning"
    "public/Docs-Offre"
    "mccc-export"
    "export"
    "versioning_json"
)

# S'assurer que tous les répertoires inscriptibles existent
for dir in "${WRITABLE_DIRS[@]}"; do
    if [ ! -d "$dir" ]; then
        mkdir -p "$dir"
    fi
done

# 1. Rétablissement de la propriété : JAMAIS root
# Si le script tourne sous root ou avec sudo, réassigner les dossiers/fichiers créés
if [ "$(id -u)" -eq 0 ] || [ -n "$SUDO_CMD" ]; then
    # Réassigner les répertoires inscriptibles et générés
    for dir in "${WRITABLE_DIRS[@]}"; do
        if [ -d "$dir" ]; then
            $SUDO_CMD chown -R "$TARGET_USER":"$TARGET_GROUP" "$dir" 2>/dev/null || true
        fi
    done

    if [ -d "public/build" ]; then
        $SUDO_CMD chown -R "$TARGET_USER":"$TARGET_GROUP" public/build 2>/dev/null || true
    fi

    if [ -d "vendor" ]; then
        $SUDO_CMD chown -R "$TARGET_USER":"$TARGET_GROUP" vendor 2>/dev/null || true
    fi

    # Réassigner la racine du projet (fichiers mis à jour par git pull)
    $SUDO_CMD chown -R "$TARGET_USER":"$TARGET_GROUP" . 2>/dev/null || true
fi

# 2. Utilisation des ACLs (méthode officielle et recommandée par Symfony)
if command -v setfacl >/dev/null 2>&1; then
    for dir in "${WRITABLE_DIRS[@]}"; do
        if [ -d "$dir" ]; then
            if [ "$TARGET_USER" != "$HTTPD_USER" ]; then
                setfacl -R -m u:"$HTTPD_USER":rwX -m u:"$TARGET_USER":rwX "$dir" 2>/dev/null || \
                $SUDO_CMD setfacl -R -m u:"$HTTPD_USER":rwX -m u:"$TARGET_USER":rwX "$dir" 2>/dev/null || true

                setfacl -dR -m u:"$HTTPD_USER":rwX -m u:"$TARGET_USER":rwX "$dir" 2>/dev/null || \
                $SUDO_CMD setfacl -dR -m u:"$HTTPD_USER":rwX -m u:"$TARGET_USER":rwX "$dir" 2>/dev/null || true
            else
                setfacl -R -m u:"$HTTPD_USER":rwX "$dir" 2>/dev/null || \
                $SUDO_CMD setfacl -R -m u:"$HTTPD_USER":rwX "$dir" 2>/dev/null || true

                setfacl -dR -m u:"$HTTPD_USER":rwX "$dir" 2>/dev/null || \
                $SUDO_CMD setfacl -dR -m u:"$HTTPD_USER":rwX "$dir" 2>/dev/null || true
            fi
        fi
    done
fi

# 3. Permissions chmod : 775 sur tous les répertoires inscriptibles
for dir in "${WRITABLE_DIRS[@]}"; do
    if [ -d "$dir" ]; then
        chmod -R 775 "$dir" 2>/dev/null || $SUDO_CMD chmod -R 775 "$dir" 2>/dev/null || true
    fi
done

# Droits 777 sur var/cache et var/log en dernier pour garantir le bon fonctionnement
# même sans ACLs lorsque l'utilisateur web ($HTTPD_USER) et CLI ($TARGET_USER) diffèrent
chmod -R 777 var/cache var/log 2>/dev/null || $SUDO_CMD chmod -R 777 var/cache var/log 2>/dev/null || true

log_success "Permissions et propriété configurées avec succès."

# --- 10. Relance des workers Messenger ---
log_info "Arrêt gracieux des workers Messenger..."
$PHP_BIN bin/console messenger:stop-workers 2>/dev/null || true
log_success "Signal d'arrêt envoyé aux workers."

# --- 11. Rechargement PHP-FPM / OPcache (si disponible) ---
if command -v systemctl >/dev/null 2>&1; then
    for php_service in php8.4-fpm php8.3-fpm php-fpm; do
        if systemctl is-active --quiet "$php_service" 2>/dev/null; then
            log_info "Rechargement de $php_service pour vider l'OPcache..."
            $SUDO_CMD systemctl reload "$php_service" 2>/dev/null || true
            break
        fi
    done
fi

echo ""
echo -e "${GREEN}${BOLD}====================================================${NC}"
echo -e "${GREEN}${BOLD}   🎉 ORéOF v2 a été mis à jour avec succès !       ${NC}"
echo -e "${GREEN}${BOLD}====================================================${NC}"
echo ""
