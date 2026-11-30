# Solver de horarios (OR-Tools CP-SAT)

Servicio HTTP que recibe parámetros de jornada, docentes y plan de estudios y devuelve un horario sin choques. Está pensado para que Laravel (Skuul) lo llame, pero no depende de él.

## Ejecutar

```bash
pip install -r requirements-dev.txt
python -m pytest            # las pruebas del modelo se omiten si falta ortools
SOLVER_TOKEN=secreto gunicorn -b 127.0.0.1:8000 app:app
curl -X POST localhost:8000/solve -H 'Authorization: Bearer secreto' \
     -H 'Content-Type: application/json' -d @examples/colegio_demo.json
```

Con Docker: `docker build -t horarios-solver .` y publicar el puerto 8000.

## Contrato

`POST /solve` recibe un JSON con `days` (1 = lunes), `blocks` (clases y recesos con hora de inicio y fin), `groups`, `teachers`, `requirements` y `options`. Ver `solver/schema.py` y `examples/colegio_demo.json`.

- Un requisito con un solo docente en `teacher_ids` lo fija; con varios, el solver elige uno para todas las horas de esa asignatura y grupo.
- `unavailable` de un docente usa `{"5": ["*"]}` para todo el día o ids de bloque concretos.
- Respuestas: `200` con `status` (`optimal`, `feasible`, `infeasible`, `unknown`), `lessons`, `metrics` y `diagnostics`; `422` si el JSON no cumple el contrato; `401` si falta el token; `503` si falta ortools.

## Estado

El modelo CP-SAT se probó con ortools 9.15: el colegio de `examples/colegio_demo.json` (2 grupos, 3 docentes, 26 horas) se resuelve de forma óptima en menos de un segundo y el verificador no encuentra violaciones. Aún no se ha probado con un colegio completo (decenas de grupos y docentes), donde conviene medir tiempos y ajustar `time_limit_seconds`.
