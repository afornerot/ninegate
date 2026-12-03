#!/bin/bash
set -e

# ============================================================
# Chargement de la configuration depuis .env et .env.local
# - .env est copié au build (figé dans l'image)
# - .env.local est monté en volume à runtime (surcharge)
# - .env.local écrase les valeurs de .env
# ============================================================

set -a
source /app/.env 2>/dev/null || true
if [ -f /app/.env.local ]; then
    source /app/.env.local 2>/dev/null || true
fi
set +a

# Deuxième passe : interpolation des références ${VAR} dans les valeurs
# (ex: LDAP_USERSDN=ou=users,${LDAP_BASEDN})
TMP_ENV=$(mktemp)
printenv > "$TMP_ENV"
envsubst < "$TMP_ENV" > "${TMP_ENV}.resolved"
while IFS='=' read -r key value; do
    case "$key" in
        ''|\#*) continue ;;
    esac
    export "$key=$value"
done < "${TMP_ENV}.resolved"
rm -f "$TMP_ENV" "${TMP_ENV}.resolved"

# ============================================================
# Bootstrap initial : génère la config slapd et charge le LDIF
# Toujours réinitialisé au démarrage pour rester cohérent avec .env/.env.local
# Les données persistent dans le volume mais la config est reconstruite
# ============================================================

echo "[openldap] Initialisation de l'annuaire LDAP..."

# Vérification des variables minimales
: "${LDAP_BASEDN:?LDAP_BASEDN doit être défini}"
: "${LDAP_USERSDN:?LDAP_USERSDN doit être défini}"
: "${LDAP_GROUPSDN:?LDAP_GROUPSDN doit être défini}"
: "${LDAP_WRITER_DN:?LDAP_WRITER_DN doit être défini}"
: "${LDAP_WRITER_PASSWORD:?LDAP_WRITER_PASSWORD doit être défini}"
: "${APP_ADMIN:?APP_ADMIN doit être défini (utilisé par template-db.ldif)}"

# o/dc de l'entrée racine : dérivés du suffixe
# (ex: dc=nine,dc=org -> dc=nine, o=Nine) ; LDAP_ROOT_O surchargeable via .env
LDAP_ROOT_DC="${LDAP_BASEDN%%,*}"
LDAP_ROOT_DC="${LDAP_ROOT_DC#*=}"
: "${LDAP_ROOT_O:=${LDAP_ROOT_DC^}}"
export LDAP_ROOT_O LDAP_ROOT_DC

# Nettoyage systématique de la config (la BDD reste persistée)
rm -rf /etc/openldap/slapd.d/*
# Le volume monté sur /var/lib/openldap masque le répertoire créé dans l'image :
# sans lui, mdb ne peut pas ouvrir la base et slaptest échoue.
mkdir -p /var/lib/openldap/openldap-data
chown -R ldap:ldap /etc/openldap/slapd.d /var/lib/openldap

# Interpolation des templates
envsubst < /opt/openldap/template-slapd.conf > /etc/openldap/slapd.conf
envsubst < /opt/openldap/template-db.ldif > /tmp/bootstrap.ldif

# Génération du hash SSHA du password writer
WRITER_HASH=$(slappasswd -h "{SSHA}" -s "${LDAP_WRITER_PASSWORD}")
sed -i "s|__WRITER_HASH__|${WRITER_HASH}|g" /etc/openldap/slapd.conf
sed -i "s|__WRITER_HASH__|${WRITER_HASH}|g" /tmp/bootstrap.ldif

# Génération du hash du root admin cn=config
CONFIG_ROOT_HASH=$(slappasswd -h "{SSHA}" -s "${LDAP_WRITER_PASSWORD}")
sed -i "s|__CONFIG_ROOT_HASH__|${CONFIG_ROOT_HASH}|g" /etc/openldap/slapd.conf

# Overlay memberof : suit l'attribut DN des groupes (LDAP_ATTR_GROUP_MEMBER_DN,
# ex: cadolesmember) ; défaut 'member' si non configuré.
GROUP_OC="${LDAP_GROUP_OC:-posixGroup}"
MEMBER_AD="${LDAP_ATTR_GROUP_MEMBER_DN:-member}"
sed -i "s|__GROUP_OC__|${GROUP_OC}|g" /etc/openldap/slapd.conf
sed -i "s|__MEMBER_AD__|${MEMBER_AD}|g" /etc/openldap/slapd.conf

# Conversion slapd.conf → slapd.d
# Au premier démarrage la base mdb n'existe pas encore : slaptest sort en
# erreur (« test would succeed using the -u switch ») mais écrit bien la config.
# On tolère donc son code de sortie, sinon set -e interrompt le script avant le
# slapadd et l'annuaire reste vide (conteneur en boucle).
slaptest -f /etc/openldap/slapd.conf -F /etc/openldap/slapd.d 2>&1 | tail -2 || true

# Chargement du bootstrap initial (n'efface pas la BDD existante)
# L'erreur n'est plus avalée : un slapadd en échec laissait un annuaire vide
# et le conteneur bouclait sans aucun message exploitable.
# Import initial : LDIF fourni (volume import.ldif) si présent, sinon bootstrap
IMPORT_LDIF=/tmp/bootstrap.ldif
if [ -s /opt/openldap/import.ldif ]; then
    IMPORT_LDIF=/opt/openldap/import.ldif
    echo "[openldap] Import du LDIF fourni : /opt/openldap/import.ldif"
fi
if ! slapadd -F /etc/openldap/slapd.d -l "${IMPORT_LDIF}" 2>/tmp/slapadd.err; then
    if grep -qi "already exists" /tmp/slapadd.err; then
        echo "[openldap] Bootstrap déjà chargé (ignoré)"
    else
        echo "[openldap] ERREUR slapadd :"
        sed 's/^/    /' /tmp/slapadd.err
    fi
fi
rm -f /tmp/slapadd.err

# Fix permissions
chown -R ldap:ldap /etc/openldap/slapd.d /var/lib/openldap

echo "[openldap] Annuaire initialisé : baseDN=${LDAP_BASEDN}, writer=${LDAP_WRITER_DN}"

# ============================================================
# Lancement de slapd en foreground
# ============================================================

# S'assurer que slapd (utilisateur ldap) peut lire/écrire ses volumes
chown -R ldap:ldap /etc/openldap/slapd.d /var/lib/openldap 2>/dev/null || true

exec slapd -h "ldap:///" -u ldap -g ldap -F /etc/openldap/slapd.d -d "${LDAP_DEBUG_LEVEL:-256}"