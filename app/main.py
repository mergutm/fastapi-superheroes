from fastapi import FastAPI, HTTPException
from app.db import get_connection

app = FastAPI(title="API Super Heroes")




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


            


