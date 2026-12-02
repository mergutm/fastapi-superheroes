from fastapi import FastAPI, HTTPException, Query
from app.db import get_connection

from pydantic import BaseModel

app = FastAPI(title="API Super Heroes")


class PoderesIn(BaseModel):
    power_ids: list[int]



@app.get("/")
def raiz():
    return {"mensaje": "Hello"}
  

@app.get("/superheros")
def listar_superheros():
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute(
                "SELECT * from superhero ORDER BY full_name"
            )
            return cursor.fetchall()

@app.get("/superheros/buscar")
def buscar_superheros(
    nombre: str | None = Query(default=None, min_length=1),
    superheroe: str | None = Query(default=None, min_length=1),
):
    """Busca superhéroes por nombre real o por nombre de superhéroe (parcial)."""
    if nombre is None and superheroe is None:
        raise HTTPException(status_code=422, detail="indica el parámetro 'nombre' o 'superheroe'")
    campo, valor = ("full_name", nombre) if nombre is not None else ("superhero_name", superheroe)
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute(
                f"""
                SELECT s.id, s.superhero_name, s.full_name, p.publisher_name,
                       COALESCE(SUM(ha.attribute_value), 0) AS total_attributes
                FROM superhero AS s
                LEFT JOIN publisher AS p ON p.id = s.publisher_id
                LEFT JOIN hero_attribute AS ha ON ha.hero_id = s.id
                WHERE s.{campo} LIKE %s
                GROUP BY s.id, s.superhero_name, s.full_name, p.publisher_name
                ORDER BY s.superhero_name
                """,
                (f"%{valor}%",),
            )
            return cursor.fetchall()


@app.get("/superheros/detalle/{hero_id}")
def detalle_superhero(hero_id: int):
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute(
                """
                SELECT s.id, s.superhero_name, s.full_name, s.height_cm, s.weight_kg,
                       p.publisher_name, g.gender, r.race, a.alignment,
                       ce.colour AS eye_colour, ch.colour AS hair_colour, cs.colour AS skin_colour
                FROM superhero AS s
                LEFT JOIN publisher AS p ON p.id = s.publisher_id
                LEFT JOIN gender AS g ON g.id = s.gender_id
                LEFT JOIN race AS r ON r.id = s.race_id
                LEFT JOIN alignment AS a ON a.id = s.alignment_id
                LEFT JOIN colour AS ce ON ce.id = s.eye_colour_id
                LEFT JOIN colour AS ch ON ch.id = s.hair_colour_id
                LEFT JOIN colour AS cs ON cs.id = s.skin_colour_id
                WHERE s.id = %s
                """,
                (hero_id,),
            )
            hero = cursor.fetchone()
            if hero is None:
                raise HTTPException(status_code=404, detail="superhero no encontrado")
            cursor.execute(
                """
                SELECT att.attribute_name, ha.attribute_value
                FROM hero_attribute AS ha
                JOIN attribute AS att ON att.id = ha.attribute_id
                WHERE ha.hero_id = %s
                ORDER BY att.id
                """,
                (hero_id,),
            )
            hero["attributes"] = cursor.fetchall()
            hero["powers"] = _poderes_de(cursor, hero_id)
            return hero


@app.get("/superpoderes")
def listar_superpoderes():
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute("SELECT id, power_name FROM superpower ORDER BY power_name")
            return cursor.fetchall()



def _poderes_de(cursor, hero_id: int) -> list:
    """Poderes actuales del superhéroe, ordenados por nombre."""
    cursor.execute(
        """
        SELECT sp.id, sp.power_name
        FROM hero_power AS hp
        JOIN superpower AS sp ON sp.id = hp.power_id
        WHERE hp.hero_id = %s
        ORDER BY sp.power_name
        """,
        (hero_id,),
    )
    return cursor.fetchall()

@app.put("/superheros/{hero_id}/poderes")
def actualizar_poderes(hero_id: int, poderes: PoderesIn):
    """Reemplaza el conjunto completo de superpoderes del superhéroe."""
    power_ids = list(dict.fromkeys(poderes.power_ids))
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
                )
                if cursor.fetchone()["n"] != len(power_ids):
                    raise HTTPException(status_code=422, detail="algún power_id no existe")
            cursor.execute("DELETE FROM hero_power WHERE hero_id = %s", (hero_id,))
            if power_ids:
                cursor.executemany(
                    "INSERT INTO hero_power (hero_id, power_id) VALUES (%s, %s)",
                    [(hero_id, pid) for pid in power_ids],
                )
            conn.commit()
            return {"powers": _poderes_de(cursor, hero_id)}


@app.delete("/superheros/{hero_id}/poderes/{power_id}")
def eliminar_poder(hero_id: int, power_id: int):
    """Elimina un superpoder del superhéroe."""
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute("SELECT id FROM superhero WHERE id = %s", (hero_id,))
            if cursor.fetchone() is None:
                raise HTTPException(status_code=404, detail="superhero no encontrado")
            cursor.execute("SELECT id FROM superpower WHERE id = %s", (power_id,))
            if cursor.fetchone() is None:
                raise HTTPException(status_code=404, detail="superpoder no encontrado")
            cursor.execute(
                "DELETE FROM hero_power WHERE hero_id = %s AND power_id = %s",
                (hero_id, power_id),
            )
            conn.commit()
            return {"powers": _poderes_de(cursor, hero_id)}


@app.get("/superhero/{name}")
def obtener_superhero(name: str):
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute(
                "SELECT full_name, superhero_name, height_cm, weight_kg FROM superhero WHERE full_name LIKE %s",
                (f"%{name}%",)  # <-- Los '%' permiten buscar coincidencias parciales
            )
            superhero = cursor.fetchall()
            if superhero is None:
                raise HTTPException(status_code=404, detail="superhero no encontrado")
            return superhero


@app.get("/superpower/{id}")
def obtener_superpower(id: str):
    with get_connection() as conn:
        with conn.cursor() as cursor:
            cursor.execute(
                "select superpower.power_name from 	superhero, hero_power, superpower where  superhero.id = hero_power.hero_id  	and hero_power.power_id = superpower.id  and superhero.id = %s ",
                (id,) 
            )
            superhero = cursor.fetchall()
            if superhero is None:
                raise HTTPException(status_code=404, detail="superhero no encontrado")
            return superhero


            


