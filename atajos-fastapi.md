# Atajos FastAPI — referencia rápida

Cheat sheet del proyecto **API Super Heroes** (FastAPI + MySQL + Uvicorn en Docker).
Todos los ejemplos provienen de `app/main.py` salvo los marcados como *ilustrativos*.

---

## 1. El contenedor de la API (`docker-compose.yml`)

```yaml
  api:
    build: .
    volumes:
      - ./app:/app/app
    command: uvicorn app.main:app --host 0.0.0.0 --port 8000 --reload
    container_name: estudiantes_api
    restart: unless-stopped
    environment:
      DB_HOST: db
      DB_PORT: "3306"
      DB_USER: root
      DB_PASSWORD: rootpass
      DB_NAME: superhero
    ports:
      - "8000:8000"
    depends_on:
      db:
        condition: service_healthy
```

### Qué hace cada parámetro

| Parámetro | Valor aquí | Explicación |
|---|---|---|
| `build` | `.` | Construye la imagen con el `Dockerfile` de la raíz (`python:3.12-slim` + `requirements.txt`). |
| `container_name` | `estudiantes_api` | Nombre fijo del contenedor (útil para `docker logs` / redes). |
| `volumes` | `./app:/app/app` | **Monta el código del host dentro del contenedor.** El volumen "tapa" el `COPY app/` de la imagen: lo que se ve es tu carpeta local. |
| `command` | `uvicorn … --reload` | Sobreescribe el `CMD` del Dockerfile al levantar el compose. `--reload` solo tiene efecto *porque* el código está montado. |
| `environment` | `DB_HOST`, `DB_PORT`, … | Variables que `app/db.py` lee con `os.getenv(...)`. `DB_HOST: db` es el **nombre del servicio MySQL** (DNS interno de la red de compose). |
| `ports` | `"8000:8000"` | `host:contenedor`. Expone la API en `http://localhost:8000`. |
| `depends_on` | `condition: service_healthy` | No arranca la API hasta que el healthcheck de `db` (definido en su servicio) responde OK. |
| `restart` | `unless-stopped` | Reinicia el contenedor si falla, pero no si lo detienes a mano. |

**Clave de desarrollo** — la pareja `volumes` + `--reload`:

```text
editar app/main.py  →  el reloader detecta el cambio  →  reinicia la app (~1 s)
                      sin docker compose build, sin recrear el contenedor
```

Cambios en `requirements.txt` (dependencias) **sí** requieren `docker compose up -d --build api`.

### El Dockerfile que lo respalda

```dockerfile
FROM python:3.12-slim
WORKDIR /app                          # carpeta de trabajo: por eso uvicorn usa "app.main"
COPY requirements.txt .
RUN pip install --no-cache-dir --default-timeout=120 --retries 5 -r requirements.txt
COPY app/ ./app/
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000"]   # arranque de producción (sin --reload)
```

---

## 2. FastAPI: la base

```python
from fastapi import FastAPI, HTTPException, Query
from pydantic import BaseModel

app = FastAPI(title="API Super Heroes")   # la app ASGI que sirve uvicorn
```

- Cada función decorada = un **endpoint**; el decorador declara método HTTP + ruta.
- Documentación automática: `http://localhost:8000/docs` (Swagger) y `/redoc`.
- Lo que devuelvas (`dict`, `list`, modelos) se serializa a JSON solo.

### 2.1 GET — leer

```python
# Sin parámetros: devuelve toda la lista
@app.get("/superheros")
def listar_superheros():
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute("SELECT * from superhero ORDER BY full_name")
            return cursor.fetchall()
```

```python
# Parámetro de RUTA: /superheros/detalle/73
@app.get("/superheros/detalle/{hero_id}")
def detalle_superhero(hero_id: int):          # tipar = valida: "abc" → error 422 automático
    ...
    if hero is None:
        raise HTTPException(status_code=404, detail="superhero no encontrado")
```

```python
# Parámetros QUERY opcionales: /superheros/buscar?nombre=Bruce
@app.get("/superheros/buscar")
def buscar_superheros(
    nombre: str | None = Query(default=None, min_length=1),      # opcional + no vacío
    superheroe: str | None = Query(default=None, min_length=1),
):
    if nombre is None and superheroe is None:
        raise HTTPException(status_code=422, detail="indica 'nombre' o 'superheroe'")
    campo, valor = ("full_name", nombre) if nombre is not None else ("superhero_name", superheroe)
    ...
    cursor.execute(f"... WHERE s.{campo} LIKE %s", (f"%{valor}%",))   # parcial: %valor%
```

Reglas de firma:

- Argumento cuyo nombre aparece entre `{}` en la ruta → **path param**.
- Argumento escalar que NO está en la ruta → **query param** (`?clave=valor`).
- Argumento tipado con `BaseModel` → viene del **body JSON** (ver POST/PUT).
- `Query(...)` añade validación y documentación: `min_length`, `max_length`, `ge`, `le`, `pattern`.

### 2.2 POST — crear *(ilustrativo, el proyecto no tiene POST)*

```python
class HeroeIn(BaseModel):        # el body se valida con Pydantic
    superhero_name: str
    full_name: str | None = None # campo opcional con default

@app.post("/superheros", status_code=201)      # 201 Created en vez de 200
def crear_superhero(heroe: HeroeIn):
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute(
                "INSERT INTO superhero (superhero_name, full_name) VALUES (%s, %s)",
                (heroe.superhero_name, heroe.full_name),
            )
            conn.commit()                        # sin commit no persiste
            return {"id": cursor.lastrowid, **heroe.model_dump()}   # lastrowid = id generado
```

### 2.3 PUT — actualizar / reemplazar

Caso real: reemplazar **todo** el conjunto de poderes de un héroe (path param + body juntos):

```python
class PoderesIn(BaseModel):
    power_ids: list[int]

@app.put("/superheros/{hero_id}/poderes")
def actualizar_poderes(hero_id: int, poderes: PoderesIn):
    power_ids = list(dict.fromkeys(poderes.power_ids))   # deduplica conservando el orden
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute("SELECT id FROM superhero WHERE id = %s", (hero_id,))
            if cursor.fetchone() is None:
                raise HTTPException(status_code=404, detail="superhero no encontrado")
            if power_ids:
                placeholders = ",".join(["%s"] * len(power_ids))
                cursor.execute(
                    f"SELECT COUNT(DISTINCT id) AS n FROM superpower WHERE id IN ({placeholders})",
                    tuple(power_ids),
                )                                            # valida que existan
                if cursor.fetchone()["n"] != len(power_ids):
                    raise HTTPException(status_code=422, detail="algún power_id no existe")
            cursor.execute("DELETE FROM hero_power WHERE hero_id = %s", (hero_id,))
            cursor.executemany(
                "INSERT INTO hero_power (hero_id, power_id) VALUES (%s, %s)",
                [(hero_id, pid) for pid in power_ids],      # un INSERT por elemento
            )
            conn.commit()
            return {"powers": _poderes_de(cursor, hero_id)}  # devolver el estado final
```

Variantes útiles: `PATCH` para actualizar un solo campo; `PUT` para reemplazo completo (semántica usada aquí).

### 2.4 DELETE — eliminar

Caso real: quitar **un** poder concreto (todo por ruta, sin body):

```python
@app.delete("/superheros/{hero_id}/poderes/{power_id}")
def eliminar_poder(hero_id: int, power_id: int):        # dos path params
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute("SELECT id FROM superhero WHERE id = %s", (hero_id,))
            if cursor.fetchone() is None:
                raise HTTPException(status_code=404, detail="superhero no encontrado")
            cursor.execute(
                "DELETE FROM hero_power WHERE hero_id = %s AND power_id = %s",
                (hero_id, power_id),
            )
            conn.commit()
            return {"powers": _poderes_de(cursor, hero_id)}
```

### 2.5 Reglas de oro con MySQL (pymysql)

```python
cursor.execute(sql, (valor,))                 # SIEMPRE placeholders %s → previene inyección SQL
cursor.execute("... LIKE %s", (f"%{v}%",))    # comodines van en el VALOR, no en el SQL
conn.commit()                                 # obligatorio tras INSERT/UPDATE/DELETE
```

- `app/db.py` configura `cursorclass=DictCursor` → cada fila llega como `dict` (por eso `fila["power_name"]`).
- `with conn:` hace rollback si la función lanza excepción dentro del bloque (p. ej. un `HTTPException` tras un `DELETE` parcial no llega a commit).
- Una `HTTPException` interrumpe la respuesta con el código y `detail` indicados.

### 2.6 Orden de rutas (trampa común)

FastAPI resuelve las rutas **en orden de declaración**. `/superheros/detalle/{id}` no choca con `/superheros/buscar` (distinto número de segmentos), pero si mezclas `/items/{id}` con `/items/nuevo`, declara **la literal primero** o el parámetro la capturará.

### 2.7 Extras que valen la pena

```python
@app.get("/x", status_code=204)                                   # código de éxito a medida
@app.get("/x", response_model=list[HeroeOut])                     # filtra/valida la respuesta
@app.get("/x", tags=["superheros"], summary="Breve descripción")  # agrupa en /docs
def f(pagina: int = Query(1, ge=1), limite: int = Query(10, le=100)): ...  # paginación validada
```

### 2.8 Probar con curl

```bash
curl "localhost:8000/superheros/buscar?nombre=Bruce"                       # GET (default)
curl -X POST localhost:8000/superheros -H 'Content-Type: application/json' \
     -d '{"superhero_name":"Foo","full_name":"Bar Foo"}'                   # body JSON
curl -X PUT localhost:8000/superheros/73/poderes -H 'Content-Type: application/json' \
     -d '{"power_ids":[1,2,3]}'
curl -X DELETE localhost:8000/superheros/73/poderes/1
```

`-X` solo es necesario fuera de GET; el header `Content-Type: application/json` solo cuando envías body.

---

## 3. Uvicorn

Uvicorn es el **servidor ASGI** que ejecuta la app: `app.main:app` significa "módulo `app/main.py`, variable `app`".

```bash
uvicorn app.main:app --host 0.0.0.0 --port 8000 --reload
```

| Parámetro | Para qué sirve |
|---|---|
| `app.main:app` | Ruta al objeto aplicación (`archivo:variable`). |
| `--host 0.0.0.0` | Escucha en todas las interfaces. **Dentro de un contenedor es obligatorio**: con `127.0.0.1` nadie fuera del contenedor vería la API. |
| `--port 8000` | Puerto interno (debe coincidir con el lado contenedor de `ports:`). |
| `--reload` | Solo desarrollo: vigila los `.py` y reinicia la app al detectar cambios. Requiere el código accesible (aquí, el volume de compose). |
| `--reload-dir /app` | Limita qué carpetas vigilar (por defecto, el directorio actual). |
| `--workers 4` | Producción: N procesos de la app. **Incompatible con `--reload`.** |
| `--log-level debug` | Más detalle (info/warning/error/critical). |
| `--timeout-keep-alive 5` | Segundos de conexiones keep-alive. |

### Cómo funciona `--reload`

```text
proceso padre (reloader)  ── vigila mtime de los .py ──▶ sin cambios: nada
        │ cambio detectado
        └─▶ termina el worker ─▶ arranca uno nuevo con el código actualizado
```

Por eso en este proyecto editar `app/main.py` se refleja en ~1 s **sin recompilar ni recrear el contenedor**. En producción se quita `--reload` (queda el `CMD` del Dockerfile) y se suben `--workers`.
