"""Verificador independiente del modelo: revisa un horario contra las reglas duras.

No depende de OR-Tools. Sirve para probar el solver, para validar horarios que
vengan de otra fuente y para calcular las métricas de calidad.
"""

from __future__ import annotations

from collections import Counter, defaultdict

from solver.schema import Lesson, Problem


def violations(problem: Problem, lessons: list[Lesson]) -> list[str]:
    found: list[str] = []
    requirements = {r.id: r for r in problem.requirements}
    group_slots = {g.id: set(problem.class_slots(g.id)) for g in problem.groups}

    by_requirement: dict[str, list[Lesson]] = defaultdict(list)
    group_cells: Counter[tuple[str, int, str]] = Counter()
    teacher_cells: Counter[tuple[str, int, str]] = Counter()
    teacher_day: Counter[tuple[str, int]] = Counter()
    teacher_week: Counter[str] = Counter()

    for lesson in lessons:
        req = requirements.get(lesson.requirement_id)
        if req is None:
            found.append(f"Clase de un requisito desconocido: {lesson.requirement_id}.")
            continue

        by_requirement[req.id].append(lesson)

        if lesson.group_id != req.group_id or lesson.subject_id != req.subject_id:
            found.append(f"{req.id}: la clase no coincide con el grupo o la asignatura del requisito.")
        if lesson.teacher_id not in req.teacher_ids:
            found.append(f"{req.id}: {lesson.teacher_id} no está entre los docentes habilitados.")
        if (lesson.day, lesson.block_id) not in group_slots.get(req.group_id, set()):
            found.append(f"{req.id}: día {lesson.day}, bloque {lesson.block_id} no es un bloque de clase del grupo.")
        if problem.teacher_blocked(lesson.teacher_id, lesson.day, lesson.block_id):
            found.append(f"{lesson.teacher_id} no está disponible el día {lesson.day} en {lesson.block_id}.")

        group_cells[(req.group_id, lesson.day, lesson.block_id)] += 1
        teacher_cells[(lesson.teacher_id, lesson.day, lesson.block_id)] += 1
        teacher_day[(lesson.teacher_id, lesson.day)] += 1
        teacher_week[lesson.teacher_id] += 1

    for (group_id, day, block_id), count in group_cells.items():
        if count > 1:
            found.append(f"El grupo {group_id} tiene {count} clases a la vez el día {day} en {block_id}.")

    for (teacher_id, day, block_id), count in teacher_cells.items():
        if count > 1:
            found.append(f"El docente {teacher_id} está en {count} grupos a la vez el día {day} en {block_id}.")

    for (teacher_id, day), count in teacher_day.items():
        limit = problem.teacher(teacher_id).max_per_day
        if limit is not None and count > limit:
            found.append(f"El docente {teacher_id} da {count} horas el día {day}; el máximo es {limit}.")

    for teacher_id, count in teacher_week.items():
        limit = problem.teacher(teacher_id).max_per_week
        if limit is not None and count > limit:
            found.append(f"El docente {teacher_id} da {count} horas por semana; el máximo es {limit}.")

    for req in problem.requirements:
        placed = by_requirement.get(req.id, [])
        if len(placed) != req.periods_per_week:
            found.append(f"{req.id}: tiene {len(placed)} horas y necesita {req.periods_per_week}.")
        if len({lesson.teacher_id for lesson in placed}) > 1:
            found.append(f"{req.id}: tiene más de un docente.")

        per_day = Counter(lesson.day for lesson in placed)
        for day, count in per_day.items():
            if count > req.max_per_day:
                found.append(f"{req.id}: {count} horas el día {day}; el máximo es {req.max_per_day}.")

        if req.double_blocks > 0 and _count_doubles(problem, req.group_id, placed) < req.double_blocks:
            found.append(f"{req.id}: exige {req.double_blocks} bloques dobles y no los tiene.")

    teachers_by_key: dict[str, set[str]] = defaultdict(set)
    for req in problem.requirements:
        if req.teacher_key is not None:
            teachers_by_key[req.teacher_key].update(lesson.teacher_id for lesson in by_requirement.get(req.id, []))

    for key, teachers in teachers_by_key.items():
        if len(teachers) > 1:
            found.append(f"Los requisitos con teacher_key {key} tienen más de un docente.")

    return found


def _count_doubles(problem: Problem, group_id: str, placed: list[Lesson]) -> int:
    """Cuenta parejas consecutivas sin reutilizar un bloque en dos parejas."""
    cells = {(lesson.day, lesson.block_id) for lesson in placed}
    total = 0

    for day in problem.days:
        taken: set[str] = set()
        for first, second in problem.adjacent_pairs(day, group_id):
            if (day, first) in cells and (day, second) in cells and first not in taken and second not in taken:
                taken.update((first, second))
                total += 1

    return total


def metrics(problem: Problem, lessons: list[Lesson]) -> dict[str, int]:
    """Calidad del horario: menos es mejor en las tres medidas."""
    teacher_cells: dict[tuple[str, int], set[str]] = defaultdict(set)
    group_cells: dict[tuple[str, int], set[str]] = defaultdict(set)
    same_day = Counter()

    for lesson in lessons:
        teacher_cells[(lesson.teacher_id, lesson.day)].add(lesson.block_id)
        group_cells[(lesson.group_id, lesson.day)].add(lesson.block_id)
        same_day[(lesson.requirement_id, lesson.day)] += 1

    teacher_gaps = 0
    for (teacher_id, day), used in teacher_cells.items():
        teacher_gaps += _gaps(_class_ids(problem, day, _teacher_groups(problem, teacher_id, lessons)), used)

    group_gaps = 0
    for (group_id, day), used in group_cells.items():
        group_gaps += _gaps([b.id for b in problem.day_blocks(day, group_id) if b.kind == "class"], used)

    return {
        "same_day_repeats": sum(count - 1 for count in same_day.values() if count > 1),
        "teacher_gaps": teacher_gaps,
        "group_gaps": group_gaps,
    }


def _teacher_groups(problem: Problem, teacher_id: str, lessons: list[Lesson]) -> list[str]:
    return sorted({lesson.group_id for lesson in lessons if lesson.teacher_id == teacher_id})


def _class_ids(problem: Problem, day: int, group_ids: list[str]) -> list[str]:
    """Bloques de clase del día para un docente, en orden, unidos entre sus grupos."""
    wanted: set[str] = set()
    for group_id in group_ids:
        wanted.update(b.id for b in problem.day_blocks(day, group_id) if b.kind == "class")

    return [b.id for b in problem.ordered_blocks() if b.id in wanted]


def _gaps(ordered_ids: list[str], used: set[str]) -> int:
    """Bloques vacíos entre la primera y la última clase del día."""
    positions = [i for i, block_id in enumerate(ordered_ids) if block_id in used]
    if len(positions) < 2:
        return 0

    return (positions[-1] - positions[0] + 1) - len(positions)
