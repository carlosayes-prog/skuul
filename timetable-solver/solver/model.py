"""Modelo CP-SAT del horario escolar.

Reglas duras: horas semanales exactas por asignatura y grupo, un grupo no tiene
dos clases a la vez, un docente no está en dos grupos a la vez, indisponibilidad
y carga máxima del docente, máximo diario por asignatura, bloques dobles y un
solo docente por asignatura y grupo. Los recesos no reciben clases.

Reglas blandas (se minimizan): asignatura repetida el mismo día, huecos del
docente y huecos del grupo entre su primera y su última clase del día.

Requiere ortools >= 9.12 (API en snake_case).
"""

from __future__ import annotations

from collections import defaultdict

from solver.schema import Lesson, Problem, Solution
from solver.verify import metrics, violations


def solve(problem: Problem) -> Solution:
    from ortools.sat.python import cp_model

    model = cp_model.CpModel()
    weights = problem.options.weights
    objective: list = []

    slots = {g.id: problem.class_slots(g.id) for g in problem.groups}
    x: dict[tuple[str, int, str], cp_model.IntVar] = {}
    teacher_terms: dict[tuple[str, int, str], list] = defaultdict(list)
    chosen: dict[tuple[str, str], cp_model.IntVar] = {}

    for req in problem.requirements:
        cells = slots[req.group_id]
        for day, block_id in cells:
            x[req.id, day, block_id] = model.new_bool_var(f"x_{req.id}_{day}_{block_id}")

        model.add(sum(x[req.id, d, b] for d, b in cells) == req.periods_per_week)

        for day in problem.days:
            today = [x[req.id, d, b] for d, b in cells if d == day]
            if not today:
                continue
            model.add(sum(today) <= req.max_per_day)
            repeats = model.new_int_var(0, req.max_per_day, f"rep_{req.id}_{day}")
            model.add(repeats >= sum(today) - 1)
            objective.append(weights.same_day_repeats * repeats)

        _add_teacher_choice(model, problem, req, cells, x, teacher_terms, chosen)
        _add_double_blocks(model, problem, req, x)

    _tie_teacher_keys(model, problem, chosen)

    group_requirements: dict[str, list] = defaultdict(list)
    for req in problem.requirements:
        group_requirements[req.group_id].append(req)

    for group in problem.groups:
        for day in problem.days:
            works = []
            for block in problem.day_blocks(day, group.id):
                if block.kind != "class":
                    continue
                cell = [x[r.id, day, block.id] for r in group_requirements[group.id] if (r.id, day, block.id) in x]
                if not cell:
                    works.append(None)
                    continue
                model.add_at_most_one(cell)
                used = model.new_bool_var(f"gused_{group.id}_{day}_{block.id}")
                model.add(sum(cell) == used)
                works.append(used)
            objective.extend(weights.group_gaps * h for h in _holes(model, works))

    _add_teacher_limits(model, problem, teacher_terms, objective)

    if objective:
        model.minimize(sum(objective))

    solver = cp_model.CpSolver()
    solver.parameters.max_time_in_seconds = problem.options.time_limit_seconds
    solver.parameters.random_seed = problem.options.seed
    solver.parameters.num_workers = problem.options.workers
    status = solver.solve(model)

    if status not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
        name = "infeasible" if status == cp_model.INFEASIBLE else "unknown"
        notes = ["No existe un horario que cumpla todas las reglas duras."] if name == "infeasible" else [
            "Se agotó el tiempo sin encontrar un horario; aumente time_limit_seconds."
        ]

        return Solution(status=name, diagnostics=notes)

    lessons: list[Lesson] = []
    for req in problem.requirements:
        teacher_id = _chosen_teacher(solver, req, chosen)
        for day, block_id in slots[req.group_id]:
            if solver.boolean_value(x[req.id, day, block_id]):
                lessons.append(
                    Lesson(
                        requirement_id=req.id,
                        group_id=req.group_id,
                        subject_id=req.subject_id,
                        teacher_id=teacher_id,
                        day=day,
                        block_id=block_id,
                    )
                )

    found = violations(problem, lessons)
    if found:
        return Solution(status="unknown", diagnostics=["El modelo produjo un horario inválido:", *found])

    return Solution(
        status="optimal" if status == cp_model.OPTIMAL else "feasible",
        lessons=lessons,
        metrics=metrics(problem, lessons),
    )


def _add_teacher_choice(model, problem, req, cells, x, teacher_terms, chosen) -> None:
    candidates = req.teacher_ids

    if len(candidates) > 1:
        picks = []
        for teacher_id in candidates:
            pick = model.new_bool_var(f"z_{req.id}_{teacher_id}")
            chosen[req.id, teacher_id] = pick
            picks.append(pick)
        model.add_exactly_one(picks)

    for teacher_id in candidates:
        for day, block_id in cells:
            cell = x[req.id, day, block_id]
            blocked = problem.teacher_blocked(teacher_id, day, block_id)

            if len(candidates) == 1:
                if blocked:
                    model.add(cell == 0)
                else:
                    teacher_terms[teacher_id, day, block_id].append(cell)
                continue

            pick = chosen[req.id, teacher_id]
            with_teacher = model.new_bool_var(f"w_{req.id}_{teacher_id}_{day}_{block_id}")
            model.add(with_teacher <= cell)
            model.add(with_teacher <= pick)
            model.add(with_teacher >= cell + pick - 1)
            if blocked:
                model.add(with_teacher == 0)
            teacher_terms[teacher_id, day, block_id].append(with_teacher)


def _tie_teacher_keys(model, problem, chosen) -> None:
    """Obliga a que los requisitos con la misma teacher_key usen el mismo docente."""
    by_key: dict[str, list] = defaultdict(list)
    for req in problem.requirements:
        if req.teacher_key is not None and len(req.teacher_ids) > 1:
            by_key[req.teacher_key].append(req)

    for requirements in by_key.values():
        first = requirements[0]
        for other in requirements[1:]:
            for teacher_id in first.teacher_ids:
                model.add(chosen[first.id, teacher_id] == chosen[other.id, teacher_id])


def _add_double_blocks(model, problem, req, x) -> None:
    if req.double_blocks == 0:
        return

    pairs = []
    for day in problem.days:
        starts = []
        for first, second in problem.adjacent_pairs(day, req.group_id):
            if (req.id, day, first) not in x or (req.id, day, second) not in x:
                continue
            start = model.new_bool_var(f"y_{req.id}_{day}_{first}")
            model.add(start <= x[req.id, day, first])
            model.add(start <= x[req.id, day, second])
            starts.append((first, second, start))
            pairs.append(start)

        for i, (first, second, start) in enumerate(starts):
            for other_first, other_second, other in starts[i + 1:]:
                if {first, second} & {other_first, other_second}:
                    model.add_at_most_one([start, other])

    model.add(sum(pairs) >= req.double_blocks)


def _add_teacher_limits(model, problem, teacher_terms, objective) -> None:
    weights = problem.options.weights
    groups_of: dict[str, set[str]] = defaultdict(set)
    for req in problem.requirements:
        for teacher_id in req.teacher_ids:
            groups_of[teacher_id].add(req.group_id)

    for teacher in problem.teachers:
        week_terms = []

        for day in problem.days:
            day_terms = []
            class_ids: list[str] = []
            wanted = set()
            for group_id in groups_of[teacher.id]:
                wanted.update(b.id for b in problem.day_blocks(day, group_id) if b.kind == "class")
            class_ids = [b.id for b in problem.ordered_blocks() if b.id in wanted]

            works = []
            for block_id in class_ids:
                terms = teacher_terms.get((teacher.id, day, block_id), [])
                if not terms:
                    works.append(None)
                    continue
                model.add_at_most_one(terms)
                used = model.new_bool_var(f"tused_{teacher.id}_{day}_{block_id}")
                model.add(sum(terms) == used)
                works.append(used)
                day_terms.append(used)
                week_terms.append(used)

            if teacher.max_per_day is not None and day_terms:
                model.add(sum(day_terms) <= teacher.max_per_day)
            objective.extend(weights.teacher_gaps * h for h in _holes(model, works))

        if teacher.max_per_week is not None and week_terms:
            model.add(sum(week_terms) <= teacher.max_per_week)


def _holes(model, works: list) -> list:
    """Variables que valen 1 por cada bloque vacío entre dos clases del mismo día.

    `works` lista, en orden, una variable booleana por bloque (None si el
    bloque nunca puede usarse).
    """
    n = len(works)
    if n < 3:
        return []

    started: list = []
    for i, work in enumerate(works):
        flag = model.new_bool_var(f"started_{id(works)}_{i}")
        terms = [v for v in ((started[i - 1] if i else None), work) if v is not None]
        if terms:
            model.add_max_equality(flag, terms)
        else:
            model.add(flag == 0)
        started.append(flag)

    remaining: list = [None] * n
    for i in range(n - 1, -1, -1):
        flag = model.new_bool_var(f"remaining_{id(works)}_{i}")
        terms = [v for v in ((remaining[i + 1] if i < n - 1 else None), works[i]) if v is not None]
        if terms:
            model.add_max_equality(flag, terms)
        else:
            model.add(flag == 0)
        remaining[i] = flag

    holes = []
    for i in range(1, n - 1):
        hole = model.new_bool_var(f"hole_{id(works)}_{i}")
        own = works[i] if works[i] is not None else 0
        model.add(hole >= started[i - 1] + remaining[i + 1] - 1 - own)
        holes.append(hole)

    return holes


def _chosen_teacher(solver, req, chosen) -> str:
    if len(req.teacher_ids) == 1:
        return req.teacher_ids[0]

    return next(t for t in req.teacher_ids if solver.boolean_value(chosen[req.id, t]))
