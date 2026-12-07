#!/usr/bin/env bash
# CI local del plugin: corre en este equipo con Docker, sin GitHub Actions.
#
#   bin/ci.sh                 todo: sintaxis en PHP 7.4–8.4, unitarias, Plugin Check,
#                             integración (HPOS y CPT) y compra en navegador (bloques y clásico)
#   bin/ci.sh --rapido        solo sintaxis y unitarias (≈ 20 s; lo usa el gancho pre-push)
#   bin/ci.sh --wc 9.9.5      otra versión de WooCommerce (por omisión la última; «anterior» = última de la versión menor previa)
#   bin/ci.sh --wp 6.7        otra versión de WordPress (por omisión la última)
#   bin/ci.sh --php 8.1       PHP del sitio de prueba (por omisión 8.3)
#   bin/ci.sh --mantener      deja la tienda temporal en http://localhost:8099 para revisarla
#
# Necesita: Docker, bash (Git Bash sirve) y Python con Playwright (pip install playwright && playwright install chromium).
# Registros y capturas de fallas: .dev/ci/<fecha-hora>/  (ignorado por git).
set -uo pipefail
cd "$(dirname "$0")/.."
export MSYS_NO_PATHCONV=1

SLUG=lion-systems-bank-transfers-for-spei
RAPIDO=0; MANTENER=0; WC=latest; WPV=latest; PHPV=8.3
while [ $# -gt 0 ]; do
	case "$1" in
		--rapido) RAPIDO=1 ;;
		--mantener) MANTENER=1 ;;
		--wc) WC="$2"; shift ;;
		--wp) WPV="$2"; shift ;;
		--php) PHPV="$2"; shift ;;
		-h|--help) sed -n '2,14p' "$0"; exit 0 ;;
		*) echo "Opción desconocida: $1" >&2; exit 2 ;;
	esac
	shift
done

ruta() { (cd "$1" && (pwd -W 2>/dev/null || pwd)); }
RAIZ=$(ruta .)
CORRIDA=".dev/ci/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$CORRIDA"
PY=${PY:-$(command -v python3 >/dev/null 2>&1 && python3 -c 'import playwright' 2>/dev/null && echo python3 || echo python)}

RESUMEN=()
FALLAS=0
etapa() { # etapa <nombre> <comando...>: corre, guarda registro y anota el resultado.
	local nombre="$1"; shift
	local log="$CORRIDA/$(echo "$nombre" | tr -cs 'A-Za-z0-9.-' '_' | sed 's/_*$//').log"
	local t0=$SECONDS
	printf '▶ %-48s' "$nombre"
	if "$@" >"$log" 2>&1; then
		printf 'OK     (%ss)\n' $((SECONDS - t0)); RESUMEN+=("OK     $nombre")
	else
		printf 'FALLA  (%ss)  → %s\n' $((SECONDS - t0)) "$log"; RESUMEN+=("FALLA  $nombre"); FALLAS=$((FALLAS + 1))
		grep -E 'FALLA|Fatal|Parse error|ERROR|Error' "$log" | head -8 | sed 's/^/      /'
	fi
}

# ------------------------------------------------------------------ 1. Sintaxis en cada PHP soportado.
sintaxis() {
	docker run --rm -v "$RAIZ:/app:ro" -w /app "php:$1-cli" sh -c \
		'for f in $(find includes lion-systems-bank-transfers-for-spei.php -name "*.php"); do php -l "$f" || exit 1; done'
}
for v in 7.4 8.0 8.1 8.2 8.3 8.4; do etapa "sintaxis PHP $v" sintaxis "$v"; done

# ------------------------------------------------------------------ 2. Unitarias (sin WordPress).
unitarias() {
	docker run --rm -v "$RAIZ:/app:ro" -w /app php:8.3-cli sh -c 'for t in tests/unitarias/*-test.php; do echo "== $t"; php "$t" || exit 1; done'
}
etapa "unitarias" unitarias

if [ "$RAPIDO" = 1 ]; then
	echo; printf '%s\n' "${RESUMEN[@]}"
	[ "$FALLAS" = 0 ] && echo "CI rápido: TODO OK" || echo "CI rápido: $FALLAS etapa(s) con falla"
	exit $((FALLAS > 0))
fi

# ------------------------------------------------------------------ 3. Paquete como se distribuye (respeta .distignore).
CONSTRUIDO=".dev/build/ci/$SLUG"
rm -rf ".dev/build/ci"; mkdir -p "$CONSTRUIDO"
tar --exclude-from=.distignore --exclude=./.dev -cf - . | tar -xf - -C "$CONSTRUIDO"
PAQ=$(ruta "$CONSTRUIDO")
PRUEBAS=$(ruta tests)

# ------------------------------------------------------------------ 4. Tienda temporal: WordPress + WooCommerce en Docker.
RED=tsmx-ci; DB=tsmx-ci-db; WEB=tsmx-ci-web; VOL=tsmx-ci-wp; PUERTO=8099
BASE="http://localhost:$PUERTO"
limpiar() {
	if [ "$MANTENER" = 1 ]; then
		echo "Tienda temporal en $BASE (usuario admin; contraseña en $CORRIDA/.admin). Para quitarla: docker rm -f $WEB $DB; docker network rm $RED; docker volume rm $VOL"
		return
	fi
	docker rm -f "$WEB" "$DB" >/dev/null 2>&1
	docker network rm "$RED" >/dev/null 2>&1
	docker volume rm "$VOL" >/dev/null 2>&1
}
docker rm -f "$WEB" "$DB" >/dev/null 2>&1; docker network rm "$RED" >/dev/null 2>&1; docker volume rm "$VOL" >/dev/null 2>&1
trap limpiar EXIT

wp() { docker exec -i "$WEB" php -d memory_limit=1G /usr/local/bin/wp --allow-root --path=/var/www/html "$@"; }

if [ "$WC" = anterior ]; then
	WC=$(curl -fsS 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=woocommerce&request%5Bfields%5D%5Bversions%5D=1' | "$PY" -c '
import sys, json
d = json.load(sys.stdin)
ult = d["version"].split(".")
prev = [int(ult[0]), int(ult[1]) - 1] if int(ult[1]) > 0 else None
vs = [v for v in d["versions"] if v != "trunk" and all(p.isdigit() for p in v.split("."))]
cands = [v for v in vs if prev and [int(x) for x in v.split(".")[:2]] == prev]
print(max(cands, key=lambda v: [int(x) for x in v.split(".")]) if cands else d["version"])')
fi
ADMIN_PASS=$("$PY" -c 'import secrets; print(secrets.token_urlsafe(18))')
( umask 077; echo "$ADMIN_PASS" > "$CORRIDA/.admin" )

montar() {
	docker network create "$RED" >/dev/null &&
	docker volume create "$VOL" >/dev/null &&
	docker volume create tsmx-ci-cache >/dev/null &&
	docker run -d --name "$DB" --network "$RED" -e MARIADB_ROOT_PASSWORD=ci -e MARIADB_DATABASE=wp mariadb:11 >/dev/null &&
	docker run -d --name "$WEB" --network "$RED" -u 0 -p "127.0.0.1:$PUERTO:$PUERTO" \
		-v "$VOL:/var/www/html" -v tsmx-ci-cache:/root/.wp-cli/cache \
		-v "$PAQ:/var/www/html/wp-content/plugins/$SLUG:ro" -v "$PRUEBAS:/pruebas:ro" \
		-e PHP_CLI_SERVER_WORKERS=6 --entrypoint php "wordpress:cli-php$PHPV" -S "0.0.0.0:$PUERTO" -t /var/www/html >/dev/null || return 1
	# Durante su arranque inicial MariaDB responde por socket sin red; se espera a que acepte TCP en la base wp.
	for i in $(seq 1 90); do docker exec "$DB" mariadb -h127.0.0.1 -uroot -pci -e 'SELECT 1' wp >/dev/null 2>&1 && break; sleep 1; done
	local ver=(); [ "$WPV" != latest ] && ver=(--version="$WPV")
	wp core download --force "${ver[@]}" &&
	wp config create --dbname=wp --dbuser=root --dbpass=ci --dbhost="$DB" --skip-check --force &&
	wp core install --url="$BASE" --title='Tienda CI' --admin_user=admin --admin_password="$ADMIN_PASS" --admin_email=admin@example.test --skip-email || return 1
	local wcv=(); [ "$WC" != latest ] && wcv=(--version="$WC")
	wp plugin install woocommerce "${wcv[@]}" --activate &&
	wp plugin activate "$SLUG" &&
	wp option update woocommerce_currency MXN &&
	wp option update woocommerce_default_country 'MX:CMX' &&
	wp option update woocommerce_coming_soon no &&
	wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json &&
	wp option update woocommerce_spei_mx_settings '{"enabled":"yes","title":"SPEI transfer","beneficiario":"Tienda CI","clabe":"032180000118359719","horas_limite":"48"}' --format=json &&
	wp wc tool run install_pages --user=admin || return 1
	echo "WordPress $(wp core version) · WooCommerce $(wp plugin get woocommerce --field=version) · PHP $PHPV"
}
etapa "tienda temporal (WC $WC, WP $WPV, PHP $PHPV)" montar
if [ "${RESUMEN[-1]:0:2}" != OK ]; then
	echo; printf '%s\n' "${RESUMEN[@]}"; echo "CI: no se pudo montar la tienda temporal"; exit 1
fi
grep -E '^WordPress ' "$CORRIDA"/tienda_temporal*.log | sed 's/^.*log://;s/^/      /'

# ------------------------------------------------------------------ 5. Plugin Check (la revisión oficial de wordpress.org) sobre el paquete.
plugin_check() {
	wp plugin install plugin-check --activate >/dev/null || return 1
	wp plugin check "$SLUG" --format=csv --fields=type,code,message,file,line > "$CORRIDA/plugin-check.csv" 2>&1
	cat "$CORRIDA/plugin-check.csv"
	! grep -q '^ERROR' "$CORRIDA/plugin-check.csv"
}
etapa "Plugin Check (errores bloquean, avisos no)" plugin_check
AVISOS=$(grep -c '^WARNING' "$CORRIDA/plugin-check.csv" 2>/dev/null || true)
[ "${AVISOS:-0}" != 0 ] && echo "      $AVISOS aviso(s) de Plugin Check en $CORRIDA/plugin-check.csv"

# ------------------------------------------------------------------ 6. Integración con pedidos HPOS y CPT.
integracion() { wp eval-file /pruebas/integracion/pruebas.php; }
modo_pedidos() { # modo_pedidos hpos|cpt
	# Con pedidos ya creados WooCommerce exige sincronizar las dos tablas antes de cambiar.
	wp wc hpos sync
	if [ "$1" = hpos ]; then wp wc hpos enable; else wp wc hpos disable; fi
	local actual; actual=$(wp option get woocommerce_custom_orders_table_enabled | tr -d '\r')
	echo "woocommerce_custom_orders_table_enabled=$actual"
	if [ "$1" = hpos ]; then [ "$actual" = yes ]; else [ "$actual" = no ]; fi
}
etapa "pedidos en HPOS" modo_pedidos hpos
etapa "integración (HPOS)" integracion
etapa "pedidos en CPT" modo_pedidos cpt
etapa "integración (CPT)" integracion

# ------------------------------------------------------------------ 7. Compra en navegador: checkout de bloques y clásico.
if ! "$PY" -c 'import playwright' 2>/dev/null; then
	RESUMEN+=("FALLA  navegador: falta Playwright (pip install playwright && playwright install chromium)"); FALLAS=$((FALLAS + 1))
else
	PRODUCTO=$(wp wc product create --name='Producto e2e' --regular_price=350 --virtual=true --user=admin --porcelain | tr -d '\r')
	PAG_BLOQUES=$(wp option get woocommerce_checkout_page_id | tr -d '\r')
	PAG_CLASICO=$(wp post create --post_type=page --post_status=publish --post_title='Pago clasico' --post_content='[woocommerce_checkout]' --porcelain | tr -d '\r')
	e2e() { # e2e <bloques|clasico> <pedidos> <ajustes 0|1>
		local pagina=$PAG_BLOQUES; [ "$1" = clasico ] && pagina=$PAG_CLASICO
		wp option update woocommerce_checkout_page_id "$pagina" >/dev/null || return 1
		BASE=$BASE WP_ADMIN=admin WP_PASS=$ADMIN_PASS PRODUCTO=$PRODUCTO CHECKOUT=$1 PEDIDOS=$2 AJUSTES=$3 \
			CHECKOUT_URL="$BASE/?page_id=$pagina" SALIDA="$CORRIDA/capturas" "$PY" -X utf8 tests/e2e/compra.py
	}
	etapa "navegador: checkout de bloques (CPT)" e2e bloques cpt 1
	etapa "navegador: checkout clásico (CPT)" e2e clasico cpt 0
	etapa "pedidos en HPOS (otra vez)" modo_pedidos hpos
	etapa "navegador: checkout de bloques (HPOS)" e2e bloques hpos 0
	wp option update woocommerce_checkout_page_id "$PAG_BLOQUES" >/dev/null
fi

echo; printf '%s\n' "${RESUMEN[@]}"
if [ "$FALLAS" = 0 ]; then echo "CI: TODO OK  (registros en $CORRIDA)"; else echo "CI: $FALLAS etapa(s) con falla  (registros en $CORRIDA)"; fi
exit $((FALLAS > 0))
