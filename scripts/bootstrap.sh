#!/usr/bin/env bash
# Instalación inicial de WordPress + WooCommerce para el minimarket (headless).
# Se puede ejecutar varias veces: no duplica nada.
#   docker compose run --rm wpcli bash /scripts/bootstrap.sh
set -euo pipefail
cd /var/www/html

echo "==> Esperando a que WordPress esté disponible…"
for i in $(seq 1 60); do
  if [ -f wp-config.php ] && wp db check >/dev/null 2>&1; then break; fi
  sleep 2
done

if ! wp core is-installed >/dev/null 2>&1; then
  echo "==> Instalando WordPress"
  wp core install \
    --url="$WP_URL" \
    --title="Minimarket Don Lucho" \
    --admin_user="$WP_ADMIN_USER" \
    --admin_password="$WP_ADMIN_PASSWORD" \
    --admin_email="$WP_ADMIN_EMAIL" \
    --skip-email
fi

echo "==> Idioma español (Perú)"
wp language core install es_PE --activate >/dev/null 2>&1 \
  || wp language core install es_ES --activate >/dev/null 2>&1 || true

echo "==> Enlaces permanentes"
wp rewrite structure '/%postname%/' --hard >/dev/null 2>&1 || wp rewrite structure '/%postname%/'

echo "==> WooCommerce"
if ! wp plugin is-installed woocommerce; then
  wp plugin install woocommerce --activate
else
  wp plugin activate woocommerce >/dev/null 2>&1 || true
fi
wp language plugin install woocommerce es_PE >/dev/null 2>&1 \
  || wp language plugin install woocommerce es_ES >/dev/null 2>&1 || true

# Quitar contenido de ejemplo de WordPress
wp post delete 1 --force >/dev/null 2>&1 || true
wp post delete 2 --force >/dev/null 2>&1 || true
wp plugin delete hello akismet >/dev/null 2>&1 || true

echo "==> Ajustes de tienda (Perú, soles)"
wp option update woocommerce_default_country 'PE:LIM'
wp option update woocommerce_currency 'PEN'
wp option update woocommerce_currency_pos 'left_space'
wp option update woocommerce_price_decimal_sep '.'
wp option update woocommerce_price_thousand_sep ','
wp option update woocommerce_price_num_decimals '2'
wp option update woocommerce_manage_stock 'yes'
wp option update woocommerce_calc_taxes 'no'
wp option update woocommerce_coming_soon 'no'
# Ajustes cosméticos del asistente de WooCommerce (no críticos si fallan).
wp option update woocommerce_task_list_hidden 'yes' >/dev/null 2>&1 || true
wp option update woocommerce_show_marketplace_suggestions 'no' >/dev/null 2>&1 || true
wp option update woocommerce_allow_tracking 'no' >/dev/null 2>&1 || true
wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json >/dev/null 2>&1 || true

echo "==> Pago contra entrega / recojo en tienda"
wp option update woocommerce_cod_settings --format=json '{
  "enabled":"yes",
  "title":"Pago contra entrega / recojo en tienda",
  "description":"Pagas en efectivo o Yape/Plin al recibir tu pedido o al recogerlo en tienda.",
  "instructions":"Te contactaremos por teléfono para confirmar tu pedido.",
  "enable_for_methods":[],
  "enable_for_virtual":"yes"
}'
for gw in bacs cheque paypal; do
  wp option update "woocommerce_${gw}_settings" --format=json '{"enabled":"no"}' >/dev/null 2>&1 || true
done

echo "==> Categorías, productos de muestra, usuario de tienda y claves API"
php -d memory_limit=512M "$(command -v wp)" eval-file /scripts/seed.php

echo
echo "Listo."
echo "  Panel de la tienda:  $WP_URL/wp-admin  (usuario: $SHOP_USER)"
echo "  Catálogo (API):      $WP_URL/wp-json/wc/store/v1/products"
