import pytest
from pydantic import ValidationError

from solver.precheck import precheck
from solver.schema import Problem
from tests.factories import demo_payload, tiny_payload, tiny_problem


def test_demo_problem_passes_the_precheck():
    assert precheck(Problem.model_validate(demo_payload())) == []


def test_overlapping_blocks_are_rejected():
    payload = tiny_payload()
    payload["blocks"][1]["start"] = "08:30"

    with pytest.raises(ValidationError, match="se solapan"):
        Problem.model_validate(payload)


def test_unknown_teacher_is_rejected():
    payload = tiny_payload()
    payload["requirements"][0]["teacher_ids"] = ["nadie"]

    with pytest.raises(ValidationError, match="docente desconocido"):
        Problem.model_validate(payload)


def test_bad_time_format_is_rejected():
    payload = tiny_payload()
    payload["blocks"][0]["start"] = "8am"

    with pytest.raises(ValidationError, match="HH:MM"):
        Problem.model_validate(payload)


def test_repeated_ids_are_rejected():
    payload = tiny_payload()
    payload["teachers"].append({"id": "t1"})

    with pytest.raises(ValidationError, match="ids repetidos"):
        Problem.model_validate(payload)


def test_group_with_more_hours_than_blocks_is_flagged():
    payload = tiny_payload()
    payload["requirements"][1]["periods_per_week"] = 8
    payload["requirements"][1]["max_per_day"] = 4

    messages = precheck(Problem.model_validate(payload))

    assert any("7mo A necesita 11 horas" in m for m in messages)


def test_teacher_with_a_weekly_cap_below_demand_is_flagged():
    payload = tiny_payload()
    payload["teachers"][0]["max_per_week"] = 2

    messages = precheck(Problem.model_validate(payload))

    assert any("Ana tiene 3 horas asignadas y solo puede dar 2" in m for m in messages)


def test_requirement_that_cannot_fit_under_its_daily_cap_is_flagged():
    payload = tiny_payload()
    payload["requirements"][1]["periods_per_week"] = 3

    messages = precheck(Problem.model_validate(payload))

    assert any("esp" in m and "solo caben 2" in m for m in messages)


def test_double_block_without_adjacent_class_blocks_is_flagged():
    payload = tiny_payload()
    payload["groups"][0]["block_ids"] = ["b2", "b3"]  # el receso queda entre ambos

    messages = precheck(Problem.model_validate(payload))

    assert any("consecutivos" in m for m in messages)


def test_class_slots_skip_breaks_and_respect_group_blocks():
    problem = tiny_problem()

    assert problem.class_slots("g1") == [
        (1, "b1"), (1, "b2"), (1, "b3"), (1, "b4"),
        (2, "b1"), (2, "b2"), (2, "b3"), (2, "b4"),
    ]
    assert problem.adjacent_pairs(1, "g1") == [("b1", "b2"), ("b3", "b4")]


def test_requirements_with_one_key_must_share_their_candidates():
    payload = tiny_payload()
    payload["requirements"][0]["teacher_key"] = "oferta-1"
    payload["requirements"][1]["teacher_key"] = "oferta-1"

    with pytest.raises(ValidationError, match="mismos docentes"):
        Problem.model_validate(payload)
