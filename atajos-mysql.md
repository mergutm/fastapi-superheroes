# Atajos MySQL — referencia rápida

Cheat sheet del proyecto **API Super Heroes** (MySQL 8.4 en Docker + la BD `superhero`).
Las consultas de ejemplo son las que realmente ejecuta `app/main.py` vía pymysql.

```text
FastAPI (pymysql :3306 interno) ──SQL──▶ MySQL (estudiantes_db)
tu equipo ──mysql cliente──▶ localhost:3307 ──▶ :3306 del contenedor
```

---

## 1. El contenedor de la base de datos (`docker-compose.yml`)

```yaml
  db:
    image: mysql:8.4
    container_name: estudiantes_db
    restart: unless-stopped
    environment:
      MYSQL_ROOT_PASSWORD: rootpass
      MYSQL_DATABASE: universidad
      MYSQL_USER: appuser
      MYSQL_PASSWORD: apppass
    ports:
      - "3307:3306"
    volumes:
      - mysql_data:/var/lib/mysql
      - ./db/:/docker-entrypoint-initdb.d/:ro
      - ./db/charset.cnf:/etc/mysql/conf.d/charset.cnf:ro
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost", "-u", "root", "-prootpass"]
      interval: 5s
      timeout: 5s
      retries: 10
```

### Qué hace cada parámetro

| Parámetro | Valor aquí | Explicación |
|---|---|---|
| `image` | `mysql:8.4` | Imagen oficial (sin `build`): servidor + cliente `mysql` listos. |
| `environment` | `MYSQL_ROOT_PASSWORD` | Password de root (la que usa la API: `DB_USER: root`). |
| | `MYSQL_DATABASE` / `MYSQL_USER` / `MYSQL_PASSWORD` | Crea una BD y un usuario extra en el primer arranque. Ojo: la BD útil del proyecto (`superhero`) la crean los scripts de init, no esta variable. |
| `ports` | `"3307:3306"` | MySQL escucha en **3306** dentro del contenedor; se publica en el host como **3307** (3306 suele estar ocupado por un MySQL local). |
| `volumes` (datos) | `mysql_data:/var/lib/mysql` | **Volume con nombre**: los datos sobreviven a `docker compose down`. Es la razón por la que los scripts de init NO se re-ejecutan en cada arranque. |
| `volumes` (init) | `./db/:/docker-entrypoint-initdb.d/:ro` | La carpeta `db/` se monta como solo lectura (`:ro`) en la ruta mágica de la imagen: ejecuta `.sql`/`.sh` **en orden alfabético y solo la primera vez** (datadir vacío): `01_reference_data.sql`, `02_hero_attribute.sql`, `03_hero_power.sql`, `init.sql`. |
| `volumes` (config) | `charset.cnf → /etc/mysql/conf.d/` | Config extra de MySQL. La del proyecto fuerza `utf8mb4` en el cliente (acentos y ñ correctos). |
| `healthcheck` | `mysqladmin ping …` | Comprueba cada 5 s (hasta 10 intentos) que MySQL responde; `api` tiene `depends_on: condition: service_healthy` → no arranca hasta que la BD está lista. |

```ini
# db/charset.cnf
[client]
default-character-set = utf8mb4
```

**Reinicializar la BD desde cero** (borra el volume y re-corre los scripts):

```bash
docker compose down -v && docker compose up -d   # -v borra mysql_data
```

---

## 2. El esquema del proyecto

Tablas clave de la BD `superhero` (definidas en `db/01_reference_data.sql` y siguientes):

```text
superhero (id PK, superhero_name, full_name, gender_id, eye_colour_id, hair_colour_id,
           skin_colour_id, race_id, publisher_id, alignment_id, height_cm, weight_kg)
publisher (id PK, publisher_name)          gender (id PK, gender)        race (id PK, race)
alignment (id PK, alignment)               colour (id PK, colour)
attribute (id PK, attribute_name)          superpower (id PK, power_name)

hero_attribute (hero_id FK→superhero, attribute_id FK→attribute, attribute_value)   -- N:M con dato
hero_power     (hero_id FK→superhero, power_id FK→superpower)                      -- N:M pura
```

- `AUTO_INCREMENT` en cada `id` → clave sustituta; pymysql la lee con `cursor.lastrowid`.
- Las FK (`CONSTRAINT fk_... FOREIGN KEY ... REFERENCES ...`) garantizan integridad: no puedes insertar un `hero_power` con un `power_id` que no exista.

---

## 3. Cliente `mysql`: comandos básicos

```bash
docker compose exec db mysql -u root -p superhero   # -p pide password (rootpass); entra directo a la BD
```

Dentro del cliente:

| Comando | Para qué |
|---|---|
| `SHOW DATABASES;` | Listar BDs (`superhero`, `universidad`, del sistema). |
| `USE superhero;` | Elegir la BD activa (equivale a conectar con `DB_NAME`). |
| `SHOW TABLES;` | Tablas de la BD activa. |
| `DESCRIBE superhero;` | Columnas, tipos y nullabilidad de una tabla. |
| `SHOW CREATE TABLE hero_power;` | DDL exacto (incluye las FK). |
| `SELECT ... LIMIT 10;` | Probar consultas acotadas. |
| `SOURCE /docker-entrypoint-initdb.d/01_reference_data.sql;` | Re-ejecutar un script a mano. |

Salidas útiles rápidas:

```sql
SELECT COUNT(*) FROM superhero;        -- 750 héroes
SELECT COUNT(*) FROM superpower;       -- 167 poderes
```

---

## 4. SELECT: los patrones que usa el proyecto

### 4.1 Lista y búsqueda parcial (LIKE)

```sql
SELECT * FROM superhero ORDER BY full_name;                 -- /superheros

SELECT full_name, superhero_name, height_cm, weight_kg
FROM superhero
WHERE full_name LIKE '%Bruce%';                             -- '/superhero/{name}'
-- el %valor% lo aporta Python: (f"%{name}%",) → coincidencia parcial en cualquier posición
```

- `%` = cualquier cantidad de caracteres; `LIKE 'Bat%'` = prefijo; `NOT LIKE` para excluir.
- **Nunca** concatenes el valor en el SQL: con `cursor.execute(sql, (valor,))` y `%s` pymysql escapa todo (inyección SQL).

### 4.2 JOIN: armar la fila completa

```sql
-- Detalle del héroe resolviendo cada id contra su catálogo (LEFT JOIN: aunque falte el dato, la fila sobrevive)
SELECT s.id, s.superhero_name, s.full_name, s.height_cm, s.weight_kg,
       p.publisher_name, g.gender, r.race, a.alignment,
       ce.colour AS eye_colour, ch.colour AS hair_colour, cs.colour AS skin_colour
FROM superhero AS s                        -- alias cortos (s, p, g, ...) para no repetir nombres
LEFT JOIN publisher AS p ON p.id = s.publisher_id
LEFT JOIN gender    AS g ON g.id = s.gender_id
LEFT JOIN race      AS r ON r.id = s.race_id
LEFT JOIN alignment AS a ON a.id = s.alignment_id
LEFT JOIN colour    AS ce ON ce.id = s.eye_colour_id    -- la misma tabla 3 veces:
LEFT JOIN colour    AS ch ON ch.id = s.hair_colour_id   -- se distingue por el alias
LEFT JOIN colour    AS cs ON cs.id = s.skin_colour_id
WHERE s.id = 73;
```

- `LEFT JOIN` vs `JOIN` (INNER): con LEFT, un héroe sin publisher sigue apareciendo con `publisher_name = NULL`; con INNER desaparecería.
- El join N:M para los poderes:

```sql
SELECT sp.id, sp.power_name
FROM hero_power AS hp                      -- tabla puente héroe↔poder
JOIN superpower AS sp ON sp.id = hp.power_id
WHERE hp.hero_id = 73
ORDER BY sp.power_name;
```

### 4.3 GROUP BY + SUM: el `total_attributes`

```sql
SELECT s.id, s.superhero_name, s.full_name, p.publisher_name,
       COALESCE(SUM(ha.attribute_value), 0) AS total_attributes
FROM superhero AS s
LEFT JOIN publisher     AS p  ON p.id  = s.publisher_id
LEFT JOIN hero_attribute AS ha ON ha.hero_id = s.id
WHERE s.superhero_name LIKE '%batman%'
GROUP BY s.id, s.superhero_name, s.full_name, p.publisher_name   -- todo lo no agregado va aquí
ORDER BY s.superhero_name;
```

- `SUM()` agrega las 6 filas de `hero_attribute` (Intelligence, Strength, …) en un total.
- `COALESCE(x, 0)` → si el héroe no tiene atributos, `SUM` da `NULL`; así devuelve 0.
- Regla: toda columna del SELECT que no está dentro de `SUM/COUNT/...` debe aparecer en el `GROUP BY`.

### 4.4 Validar existencia antes de escribir

```sql
SELECT COUNT(DISTINCT id) AS n FROM superpower WHERE id IN (1, 2, 3);   -- debe = nº de ids enviados
```

`IN (…)` con la lista de placeholders `%s,%s,%s` que construye Python.

---

## 5. INSERT / UPDATE / DELETE y transacciones

```sql
-- Reemplazo completo del set de poderes (lo hace PUT /superheros/{id}/poderes)
DELETE FROM hero_power WHERE hero_id = 73;
INSERT INTO hero_power (hero_id, power_id) VALUES (73, 1), (73, 6), (73, 92);  -- executemany

-- Quitar un solo poder (DELETE del proyecto)
DELETE FROM hero_power WHERE hero_id = 73 AND power_id = 1;

-- Un UPDATE de ejemplo (parcial, un solo campo)
UPDATE superhero SET weight_kg = 95 WHERE id = 73;

-- Un INSERT con id generado (POST ilustrativo)
INSERT INTO superhero (superhero_name, full_name) VALUES ('Foo', 'Bar Foo');  -- id → AUTO_INCREMENT
```

Desde Python con pymysql:

```python
cursor.execute(sql, (hero_id, power_id))   # %s SIEMPRE; nunca f-strings con datos
conn.commit()                              # sin commit, DELETE/INSERT/UPDATE no persisten
# si la función lanza una excepción dentro de "with conn:", pymysql hace ROLLBACK:
# un borrado a medias no queda commit-eado
```

---

## 6. DDL mínimo para leer el proyecto

```sql
CREATE TABLE superhero.publisher (          -- nombre BD . tabla (scripts calificados)
  id INT NOT NULL AUTO_INCREMENT,           -- entero + auto-generado
  publisher_name varchar(50) DEFAULT NULL,
  CONSTRAINT pk_publisher PRIMARY KEY (id)
);

CONSTRAINT fk_sup_pub FOREIGN KEY (publisher_id) REFERENCES superhero.publisher (id)
```

- `INT NOT NULL AUTO_INCREMENT` + `PRIMARY KEY` = clave sustituta estándar.
- `varchar(n)` longitud máxima; `DEFAULT NULL` = columna opcional.
- Los scripts de init arrancan con `DROP DATABASE IF EXISTS superhero; CREATE DATABASE superhero;` → idempotentes solo porque primero destruyen.

---

## 7. Comandos útiles del contenedor

| Comando | Para qué |
|---|---|
| `docker compose exec db mysql -u root -p superhero` | Consola SQL interactiva. |
| `docker compose exec db mysql -u root -prootpass superhero -e "SELECT COUNT(*) FROM superhero;"` | Consulta one-liner (`-e`). |
| `docker compose exec db mysqladmin -u root -prootpass ping` | Lo mismo que ejecuta el healthcheck. |
| `docker compose logs db` | Ver el arranque y la ejecución de los scripts de init. |
| `docker compose down -v` | Borrar TODO (incluidos los datos) para re-inicializar. |
