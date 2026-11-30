"""Problemas de ejemplo para las pruebas."""

from __future__ import annotations

from copy import deepcopy

from solver.schema import Lesson, Problem


def tiny_payload() -> dict:
    """Un grupo, dos docentes, dos días y un receso."""
    return {
        "days": [1, 2],
        "blocks": [
            {"id": "b1", "start": "08:00", "end": "08:45"},
            {"id": "b2", "start": "08:45", "end": "09:30"},
            {"id": "r1", "start": "09:30", "end": "09:45", "kind": "break"},
            {"id": "b3", "start": "09:45", "end": "10:30"},
            {"id": "b4", "start": "10:30", "end": "11:15"},
        ],
        "groups": [{"id": "g1", "name": "7mo A"}],
        "teachers": [{"id": "t1", "name": "Ana"}, {"id": "t2", "name": "Luis"}],
        "requirements": [
            {
                "id": "mat",
                "group_id": "g1",
                "subject_id": "matematicas",
                "periods_per_week": 3,
                "max_per_day": 2,
                "double_blocks": 1,
                "teacher_ids": ["t1"],
            },
            {
                "id": "esp",
                "group_id": "g1",
                "subject_id": "espanol",
                "periods_per_week": 2,
                "max_per_day": 1,
                "teacher_ids": ["t2"],
            },
        ],
        "options": {"time_limit_seconds": 10},
    }


def tiny_problem(**overrides) -> Problem:
    payload = deepcopy(tiny_payload())
    payload.update(overrides)

    return Problem.model_validate(payload)


def tiny_lessons() -> list[Lesson]:
    """Un horario válido a mano para tiny_problem."""

    def lesson(req: str, subject: str, teacher: str, day: int, block: str) -> Lesson:
        return Lesson(
            requirement_id=req, group_id="g1", subject_id=subject, teacher_id=teacher, day=day, block_id=block
        )

    return [
        lesson("mat", "matematicas", "t1", 1, "b1"),
        lesson("mat", "matematicas", "t1", 1, "b2"),
        lesson("mat", "matematicas", "t1", 2, "b1"),
        lesson("esp", "espanol", "t2", 1, "b3"),
        lesson("esp", "espanol", "t2", 2, "b3"),
    ]


def demo_payload() -> dict:
    """Dos grupos, tres docentes, cinco días: un colegio pequeño."""
    blocks = [
        {"id": "b1", "start": "07:00", "end": "07:45"},
        {"id": "b2", "start": "07:45", "end": "08:30"},
        {"id": "b3", "start": "08:30", "end": "09:15"},
        {"id": "r1", "start": "09:15", "end": "09:35", "kind": "break"},
        {"id": "b4", "start": "09:35", "end": "10:20"},
        {"id": "b5", "start": "10:20", "end": "11:05"},
        {"id": "b6", "start": "11:05", "end": "11:50"},
    ]
    requirements = []
    for group in ("g1", "g2"):
        requirements += [
            {"id": f"{group}-mat", "group_id": group, "subject_id": "matematicas", "periods_per_week": 5,
             "max_per_day": 1, "teacher_ids": ["t1"]},
            {"id": f"{group}-esp", "group_id": group, "subject_id": "espanol", "periods_per_week": 5,
             "max_per_day": 1, "teacher_ids": ["t2"]},
            {"id": f"{group}-cie", "group_id": group, "subject_id": "ciencias", "periods_per_week": 3,
             "max_per_day": 2, "double_blocks": 1, "teacher_ids": ["t3"]},
        ]

    return {
        "days": [1, 2, 3, 4, 5],
        "blocks": blocks,
        "groups": [{"id": "g1", "name": "7mo A"}, {"id": "g2", "name": "7mo B"}],
        "teachers": [
            {"id": "t1", "name": "Ana", "max_per_day": 4},
            {"id": "t2", "name": "Luis"},
            {"id": "t3", "name": "Marta", "unavailable": {"5": ["*"]}},
        ],
        "requirements": requirements,
        "options": {"time_limit_seconds": 20},
    }
