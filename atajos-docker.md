# Atajos Docker — referencia rápida

Cheat sheet del proyecto **API Super Heroes**: 3 servicios — `db` (MySQL), `api` (FastAPI) y `web` (Apache+PHP).
Sintaxis Compose v2: `docker compose` (con espacio, sin guion).

```text
docker-compose.yml + .env ──▶ docker compose up -d --build ──▶ 3 contenedores en la red del proyecto
```

---

## 1. Construir y lanzar

```bash
docker compose up -d --build        # construye/reconstruye imágenes y lanza TODO en 2º plano
docker compose up -d --build web    # reconstruir y relanzar SOLO un servicio
docker compose up -d                # lanzar sin reconstruir (usa imágenes ya construidas)
docker compose build --no-cache api # forzar rebuild sin caché (reinstala dependencias)
docker compose up                   # en PRIMER plano: logs intercalados; Ctrl+C detiene
```

- `--build` es lo que hace falta tras cambiar un `Dockerfile`, `requirements.txt` o el PHP de `php/src/`: sin él, `up` reutiliza la imagen anterior.
- `api` **no** necesita rebuild para cambios de Python: el código va montado por volume (`./app:/app/app`) y uvicorn corre con `--reload`.
- El orden de arranque lo resuelve compose: `web` → `api` → `db (healthy)` según `depends_on`.
- Puerto y credenciales salen del `.env` (interpolación `${VAR}`).

## 2. Listar y ver estado

```bash
docker compose ps             # servicios del proyecto: estado, puertos publicados
docker compose ps -a          # incluye los detenidos
docker ps                     # TODOS los contenedores del host (no solo el proyecto)
docker ps --format '{{.Names}}\t{{.Status}}\t{{.Ports}}'    # salida compacta a medida
docker compose ls             # proyectos compose activos y su carpeta
docker images                 # imágenes locales (…-api, …-web, mysql:8.4, php:8.3-apache)
docker compose config         # YAML final con el .env ya interpolado (validar sin arrancar)
```

- `(healthy)` junto a `estudiantes_db` = el healthcheck (`mysqladmin ping`) está pasando.
- `docker compose config | grep published` es la forma rápida de ver qué puertos quedaron mapeados.

## 3. Detener / reiniciar

```bash
docker compose stop           # detiene; los contenedores se conservan (up -d los reutiliza)
docker compose restart api    # reinicia UN servicio (p. ej. tras colgar algo)
docker compose down           # detiene y ELIMINA contenedores + red; el volume mysql_data PERSISTE
docker compose down -v        # además BORRA los volumes → la BD se reinicializa con db/*.sql
docker compose rm -sf web     # fuerza borrado del contenedor de un servicio
```

**Ojo con `-v`**: los scripts de `/docker-entrypoint-initdb.d/` solo corren con el datadir vacío, así que tras `down -v` el MySQL se siembra de nuevo (cualquier poder editado en `hero_power` vuelve al estado original).

## 4. Logs

```bash
docker compose logs                 # historial completo de todos los servicios
docker compose logs -f              # seguir en vivo (Ctrl+C sale SIN detener nada)
docker compose logs -f api web      # seguir solo algunos servicios
docker compose logs api --tail 50   # últimas 50 líneas
docker compose logs api --since 5m  # solo desde hace 5 minutos
docker compose logs db 2>&1 | grep -i error    # filtrar errores
docker logs estudiantes_api         # equivalente, por nombre de contenedor
```

Tip de este proyecto: `docker compose logs -f api` mientras editas `app/main.py` — verás
`StatReload detected changes in 'app/main.py'. Reloading...` sin reconstruir nada.

## 5. Ejecutar dentro de los contenedores

```bash
docker compose exec db mysql -u root -p superhero      # consola MySQL interactiva
docker compose exec -T db printenv MYSQL_ROOT_PASSWORD # ver variables de entorno (-T: sin TTY, para pipes)
docker compose exec api sh                             # shell dentro del contenedor Python
docker compose exec web ls /var/www/html               # qué quedó copiado (index.php, assets/…)
docker compose exec web php -m                         # extensiones PHP cargadas (curl, …)
```

- `exec` exige el contenedor corriendo; para uno detenido: `docker compose run --rm api sh`.

## 6. Flujo típico del proyecto

| Quiero… | Comando |
|---|---|
| Primer arranque / cambié Dockerfile, requirements o PHP | `docker compose up -d --build` |
| Cambié `app/main.py` (Python) | nada: guardar y mirar `docker compose logs -f api` |
| Cambiar puertos o contraseñas | editar `.env` → `docker compose up -d` |
| Ver por qué no arranca | `docker compose ps` + `docker compose logs -f <servicio>` |
| Reinicializar la BD | `docker compose down -v && docker compose up -d` |
| Inspeccionar la BD | `docker compose exec db mysql -u root -p superhero` |
| Validar el compose/.env sin arrancar | `docker compose config` |

## 7. Limpieza (con cuidado)

```bash
docker system df               # cuánto ocupan imágenes, contenedores y volumes
docker system prune            # borra contenedores parados, redes huérfanas e imágenes colgantes
docker system prune -a         # además imágenes no usadas (se re-descargan al construir)
```

Los **volumes** no se tocan con `prune` salvo que añadas `--volumes` (o uses `down -v`): ahí vive la BD.
