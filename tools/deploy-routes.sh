#!/usr/bin/env bash
# tools/deploy-routes.sh
# Herplaatst alle route-bestanden in de draaiende garagepro-app container.
# Gebruik: bash tools/deploy-routes.sh
# Nodig na: docker-compose down && docker-compose up  (of --build)
set -e

CONTAINER="garagepro-app"
TARGET="/var/www/html/routes"

echo "==> Route-bestanden deployen naar $CONTAINER:$TARGET"

docker exec "$CONTAINER" mkdir -p "$TARGET"

deploy_file() {
  local name="$1"
  local content="$2"
  echo "$content" | docker exec -i "$CONTAINER" sh -c "cat > $TARGET/$name"
  echo "    ✓ $name"
}

deploy_file "auth.php" '<?php
/** routes/auth.php — Authenticatie + universele zoekfunctie */
$router->post("/api/v1/auth/login",   "AuthController@login");
$router->post("/api/v1/auth/register","AuthController@register");
$router->post("/api/v1/auth/refresh", "AuthController@refresh");
$router->post("/api/v1/auth/logout",  "AuthController@logout");
$router->get("/api/v1/search",        "SearchController@search");
$router->get("/api/v1/search/quick",  "SearchController@quickSearch");'

deploy_file "customers.php" '<?php
/** routes/customers.php — Klanten + GDPR */
$router->get("/api/v1/customers",                  "CustomerController@index");
$router->get("/api/v1/customers/search",           "CustomerController@search");
$router->post("/api/v1/customers",                 "CustomerController@store");
$router->get("/api/v1/customers/{id}",             "CustomerController@show");
$router->put("/api/v1/customers/{id}",             "CustomerController@update");
$router->delete("/api/v1/customers/{id}",          "CustomerController@destroy");
$router->post("/api/v1/customers/{id}/gdpr-erase", "CustomerController@gdprErase");
$router->get("/api/v1/customers/{id}/gdpr-export", "CustomerController@gdprExport");'

echo ""
echo "==> Kopieer overige route-bestanden vanuit /tmp/routes (als aanwezig)"
if [ -d /tmp/routes ]; then
  docker cp /tmp/routes/. "$CONTAINER:$TARGET/"
  echo "    ✓ Alle bestanden vanuit /tmp/routes gekopieerd"
else
  echo "    ⚠ /tmp/routes niet gevonden — run dit script opnieuw na 'python3 tools/create-routes.py'"
fi

docker exec "$CONTAINER" chown -R www-data:www-data "$TARGET"
echo ""
echo "==> Klaar! Voer smoke-test uit:"
echo "   curl -s -o /dev/null -w '%{http_code}' http://localhost:8099/api/v1/customers"
