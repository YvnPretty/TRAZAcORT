#!/usr/bin/env bash
set -euo pipefail
image="${1:-trazacost:mariadb-check-20261212}"
name="trazacost-copy-check-$RANDOM-$$"
pg="$name-pg"
my="$name-my"
test_password="local-test-${RANDOM}-${RANDOM}-$$"
docker network create --internal "$name" >/dev/null
cleanup() {
  docker rm -fv "$pg" "$my" >/dev/null 2>&1 || true
  docker network rm "$name" >/dev/null 2>&1 || true
}
trap cleanup EXIT
docker run -d --name "$pg" --network "$name" --network-alias pg \
 -e POSTGRES_DB=trazacost_test -e POSTGRES_USER=traza -e POSTGRES_PASSWORD="$test_password" postgres:17-alpine >/dev/null
docker run -d --name "$my" --network "$name" --network-alias maria \
 -e MARIADB_DATABASE=trazacost_test -e MARIADB_USER=traza -e MARIADB_PASSWORD="$test_password" \
 -e MARIADB_ROOT_PASSWORD="$test_password-root" mariadb:11.4 >/dev/null
for i in {1..25}; do
  if docker exec "$pg" pg_isready -h 127.0.0.1 -U traza -d trazacost_test >/dev/null 2>&1 \
    && docker exec -e MYSQL_PWD="$test_password" "$my" mariadb -h 127.0.0.1 -u traza trazacost_test -e 'SELECT 1' >/dev/null 2>&1; then break; fi
  sleep 2
done
pgurl="pgsql://traza:$test_password@pg:5432/trazacost_test"
myurl="mariadb://traza:$test_password@maria:3306/trazacost_test"
test_key="base64:$(openssl rand -base64 32)"
artisan() {
  docker run --rm --network "$name" --entrypoint php -e APP_ENV=testing -e APP_KEY="$test_key" \
    -e APP_URL=http://localhost -e DB_URL="$pgurl" -e TRAZACOST_SOURCE_PG_URL="$pgurl" \
    -e TRAZACOST_MARIADB_URL="$myurl" -e TRAZACOST_IMPORT_WRITE=yes "$image" artisan "$@"
}
artisan migrate --database=pgsql --force
artisan migrate --database=mariadb --force
docker exec -i "$pg" psql -v ON_ERROR_STOP=1 -U traza -d trazacost_test <<'SQL'
INSERT INTO customers (id,name,phone,active) VALUES (71,'Cliente de prueba','5550100200',true);
INSERT INTO users (id,name,email,password,role,active,customer_id) VALUES (72,'Auditoría México','demo@example.test','test-hash','cliente',true,71);
INSERT INTO projects (id,customer_id,name,status) VALUES (73,71,'Proyecto de prueba','active');
INSERT INTO project_milestones (id,project_id,title,status) VALUES (74,73,'Diseño','active');
INSERT INTO project_movements (id,project_id,user_id,kind,concept,occurred_on,original_cents,mxn_cents)
 VALUES (75,73,72,'invoice','Factura de prueba','2026-01-01',25000,25000);
INSERT INTO project_events (id,project_id,user_id,actor,action,"after") VALUES (76,73,72,'Prueba','project.created','{"status":"active"}');
INSERT INTO project_messages (id,project_id,user_id,author,author_role,visibility,body)
 VALUES (77,73,72,'Prueba','cliente','shared','Mensaje de prueba');
INSERT INTO project_repositories (project_id,repository,branch,client_visible) VALUES (73,'equipo/demo','main',true);
INSERT INTO project_members (project_id,user_id) VALUES (73,72);
INSERT INTO project_budget_versions (id,project_id,user_id,number,label,actor,totals,items,created_at)
 VALUES (80,73,72,1,'Versión inicial','Auditoría México','{"cost":0,"surcharges":0,"total_cost":0}','[]','2026-01-02 12:00:00');
INSERT INTO github_connections (user_id,github_id,login,token) VALUES (72,78,'demo','fixture-only');
INSERT INTO project_repository_proposals (id,project_id,user_id,repository,branch) VALUES (79,73,72,'equipo/demo','main');
SQL
artisan trazacost:transfer-mariadb
artisan trazacost:transfer-mariadb --copy
artisan trazacost:transfer-mariadb --verify
if artisan trazacost:transfer-mariadb --copy; then
  echo 'Error: se aceptó sobrescribir un destino con datos.' >&2; exit 1
fi
after=$(docker exec -e MYSQL_PWD="$test_password" "$my" mariadb -h 127.0.0.1 -u traza trazacost_test -N -B -e "
 INSERT INTO project_movements(project_id,kind,concept,occurred_on,original_cents,mxn_cents) VALUES (73,'payment','Prueba de secuencia','2026-01-02',15000,15000);
 SELECT LAST_INSERT_ID();")
[[ "$after" -gt 75 ]]
echo 'Transferencia comprobada entre PostgreSQL y MariaDB; el destino conserva los datos y sus secuencias.'

