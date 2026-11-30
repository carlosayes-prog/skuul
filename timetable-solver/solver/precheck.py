"""Revisiones rápidas que detectan problemas imposibles antes de resolver."""

from __future__ import annotations

from collections import defaultdict

from solver.schema import Problem


def precheck(problem: Problem) -> list[str]:
    """Devuelve frases que explican por qué el problema no tiene solución."""
    messages: list[str] = []
    slots = {g.id: problem.class_slots(g.id) for g in problem.groups}

    demand_by_group: dict[str, int] = defaultdict(int)
    for req in problem.requirements:
        demand_by_group[req.group_id] += req.periods_per_week

    for group in problem.groups:
        demand = demand_by_group[group.id]
        capacity = len(slots[group.id])
        if demand > capacity:
            label = group.name or group.id
            messages.append(
                f"El grupo {label} necesita {demand} horas por semana y solo tiene {capacity} bloques de clase."
            )

    for req in problem.requirements:
        per_day = defaultdict(int)
        for day, _ in slots[req.group_id]:
            per_day[day] += 1
        reachable = sum(min(req.max_per_day, count) for count in per_day.values())
        if req.periods_per_week > reachable:
            messages.append(
                f"{req.id}: pide {req.periods_per_week} horas pero con máximo {req.max_per_day} por día solo caben {reachable}."
            )

        if req.double_blocks > 0:
            if 2 * req.double_blocks > req.periods_per_week:
                messages.append(f"{req.id}: {req.double_blocks} bloques dobles no caben en {req.periods_per_week} horas.")
            pairs = sum(len(problem.adjacent_pairs(day, req.group_id)) for day in problem.days)
            if pairs == 0:
                messages.append(f"{req.id}: el grupo no tiene bloques de clase consecutivos para un bloque doble.")

    fixed_demand: dict[str, int] = defaultdict(int)
    fixed_slots: dict[str, set[tuple[int, str]]] = defaultdict(set)
    for req in problem.requirements:
        if len(req.teacher_ids) == 1:
            teacher_id = req.teacher_ids[0]
            fixed_demand[teacher_id] += req.periods_per_week
            fixed_slots[teacher_id].update(slots[req.group_id])

    for teacher_id, demand in fixed_demand.items():
        teacher = problem.teacher(teacher_id)
        free = sum(1 for day, block in fixed_slots[teacher_id] if not problem.teacher_blocked(teacher_id, day, block))
        limits = [free]
        if teacher.max_per_week is not None:
            limits.append(teacher.max_per_week)
        if teacher.max_per_day is not None:
            limits.append(teacher.max_per_day * len(problem.days))
        capacity = min(limits)
        if demand > capacity:
            label = teacher.name or teacher.id
            messages.append(f"El docente {label} tiene {demand} horas asignadas y solo puede dar {capacity}.")

    return messages
