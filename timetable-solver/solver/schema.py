"""Contrato JSON entre Laravel y el solver de horarios.

Los bloques horarios son una plantilla compartida por todos los grupos: dos
bloques distintos nunca se solapan en el tiempo, de modo que comparar por id
equivale a comparar por hora. Los grupos de jornadas distintas (por ejemplo
primaria y secundaria) usan bloques distintos de la misma plantilla.
"""

from __future__ import annotations

import re
from typing import Literal

from pydantic import BaseModel, Field, field_validator, model_validator

_HHMM = re.compile(r"^([01]\d|2[0-3]):[0-5]\d$")

# En la lista de indisponibilidad de un docente, "*" significa todo el día.
WHOLE_DAY = "*"


def minutes(value: str) -> int:
    hours, mins = value.split(":")
    return int(hours) * 60 + int(mins)


class Block(BaseModel):
    id: str = Field(min_length=1)
    start: str
    end: str
    kind: Literal["class", "break"] = "class"
    # None = todos los días del problema.
    days: list[int] | None = None

    @field_validator("start", "end")
    @classmethod
    def _check_time(cls, value: str) -> str:
        if not _HHMM.match(value):
            raise ValueError("use el formato HH:MM de 24 horas")
        return value

    @model_validator(mode="after")
    def _check_order(self) -> Block:
        if minutes(self.end) <= minutes(self.start):
            raise ValueError("el bloque debe terminar después de empezar")
        return self


class Group(BaseModel):
    id: str = Field(min_length=1)
    name: str = ""
    # None = todos los bloques de clase. Los recesos siempre aplican.
    block_ids: list[str] | None = None


class Teacher(BaseModel):
    id: str = Field(min_length=1)
    name: str = ""
    # día ISO (1 = lunes) -> ids de bloque, o ["*"] para todo el día.
    unavailable: dict[int, list[str]] = Field(default_factory=dict)
    max_per_day: int | None = Field(default=None, ge=1)
    max_per_week: int | None = Field(default=None, ge=1)


class Requirement(BaseModel):
    """Cuántas horas semanales recibe un grupo de una asignatura.

    Con un solo docente en `teacher_ids` la asignación es fija. Con varios, el
    solver elige uno solo para todas las horas de la asignatura en ese grupo.
    """

    id: str = Field(min_length=1)
    group_id: str
    subject_id: str
    periods_per_week: int = Field(ge=1)
    max_per_day: int = Field(default=2, ge=1)
    # Cuántas parejas de bloques de clase consecutivos exige (cuentan dentro
    # de periods_per_week).
    double_blocks: int = Field(default=0, ge=0)
    teacher_ids: list[str] = Field(min_length=1)
    # Los requisitos con la misma clave (por ejemplo, la misma oferta de curso en
    # varias secciones) comparten docente y deben tener los mismos candidatos.
    teacher_key: str | None = None


class Weights(BaseModel):
    same_day_repeats: int = Field(default=5, ge=0)
    teacher_gaps: int = Field(default=3, ge=0)
    group_gaps: int = Field(default=10, ge=0)


class Options(BaseModel):
    time_limit_seconds: float = Field(default=30, gt=0, le=600)
    seed: int = 1
    workers: int = Field(default=8, ge=1, le=64)
    weights: Weights = Field(default_factory=Weights)


class Lesson(BaseModel):
    requirement_id: str
    group_id: str
    subject_id: str
    teacher_id: str
    day: int
    block_id: str


class Problem(BaseModel):
    days: list[int] = Field(min_length=1)
    blocks: list[Block] = Field(min_length=1)
    groups: list[Group] = Field(min_length=1)
    teachers: list[Teacher] = Field(min_length=1)
    requirements: list[Requirement] = Field(min_length=1)
    options: Options = Field(default_factory=Options)

    @model_validator(mode="after")
    def _check_references(self) -> Problem:
        if len(set(self.days)) != len(self.days) or any(d < 1 or d > 7 for d in self.days):
            raise ValueError("days debe tener días ISO únicos entre 1 y 7")

        for label, items in (
            ("blocks", self.blocks),
            ("groups", self.groups),
            ("teachers", self.teachers),
            ("requirements", self.requirements),
        ):
            ids = [item.id for item in items]
            if len(set(ids)) != len(ids):
                raise ValueError(f"{label} tiene ids repetidos")

        ordered = self.ordered_blocks()
        for previous, current in zip(ordered, ordered[1:]):
            if minutes(current.start) < minutes(previous.end):
                raise ValueError(f"los bloques {previous.id} y {current.id} se solapan")

        days = set(self.days)
        class_ids = {b.id for b in self.blocks if b.kind == "class"}
        block_ids = {b.id for b in self.blocks}

        for block in self.blocks:
            if block.days is not None and not set(block.days) <= days:
                raise ValueError(f"el bloque {block.id} usa días fuera de days")

        for group in self.groups:
            if group.block_ids is not None and not set(group.block_ids) <= class_ids:
                raise ValueError(f"el grupo {group.id} usa bloques que no son de clase")

        for teacher in self.teachers:
            for day, ids in teacher.unavailable.items():
                if day not in days:
                    raise ValueError(f"el docente {teacher.id} tiene indisponibilidad en un día fuera de days")
                if not {i for i in ids if i != WHOLE_DAY} <= block_ids:
                    raise ValueError(f"el docente {teacher.id} usa bloques desconocidos")

        group_ids = {g.id for g in self.groups}
        teacher_ids = {t.id for t in self.teachers}
        for req in self.requirements:
            if req.group_id not in group_ids:
                raise ValueError(f"{req.id}: grupo desconocido {req.group_id}")
            if not set(req.teacher_ids) <= teacher_ids:
                raise ValueError(f"{req.id}: docente desconocido")
            if len(set(req.teacher_ids)) != len(req.teacher_ids):
                raise ValueError(f"{req.id}: teacher_ids repetidos")

        pools: dict[str, set[str]] = {}
        for req in self.requirements:
            if req.teacher_key is None:
                continue
            pool = set(req.teacher_ids)
            if pools.setdefault(req.teacher_key, pool) != pool:
                raise ValueError(f"{req.id}: los requisitos con teacher_key {req.teacher_key} deben tener los mismos docentes")

        return self

    def ordered_blocks(self) -> list[Block]:
        return sorted(self.blocks, key=lambda b: minutes(b.start))

    def group(self, group_id: str) -> Group:
        return next(g for g in self.groups if g.id == group_id)

    def teacher(self, teacher_id: str) -> Teacher:
        return next(t for t in self.teachers if t.id == teacher_id)

    def day_blocks(self, day: int, group_id: str) -> list[Block]:
        """Bloques de un grupo en un día, en orden, con sus recesos."""
        allowed = self.group(group_id).block_ids
        allowed_set = None if allowed is None else set(allowed)

        return [
            b
            for b in self.ordered_blocks()
            if (b.days is None or day in b.days)
            and (b.kind == "break" or allowed_set is None or b.id in allowed_set)
        ]

    def class_slots(self, group_id: str) -> list[tuple[int, str]]:
        return [
            (day, b.id)
            for day in sorted(self.days)
            for b in self.day_blocks(day, group_id)
            if b.kind == "class"
        ]

    def adjacent_pairs(self, day: int, group_id: str) -> list[tuple[str, str]]:
        """Parejas de bloques de clase vecinos, sin receso en medio."""
        blocks = self.day_blocks(day, group_id)

        return [
            (a.id, b.id)
            for a, b in zip(blocks, blocks[1:])
            if a.kind == "class" and b.kind == "class"
        ]

    def teacher_blocked(self, teacher_id: str, day: int, block_id: str) -> bool:
        ids = self.teacher(teacher_id).unavailable.get(day, [])

        return WHOLE_DAY in ids or block_id in ids


class Solution(BaseModel):
    status: Literal["optimal", "feasible", "infeasible", "unknown"]
    lessons: list[Lesson] = Field(default_factory=list)
    metrics: dict[str, int] = Field(default_factory=dict)
    diagnostics: list[str] = Field(default_factory=list)
