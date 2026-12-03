import pytest

pytest.importorskip("ortools")

from solver.model import solve  # noqa: E402
from solver.schema import Problem  # noqa: E402
from solver.verify import violations  # noqa: E402
from tests.factories import demo_payload, tiny_payload, tiny_problem  # noqa: E402


def test_tiny_problem_is_solved_without_violations():
    problem = tiny_problem()

    solution = solve(problem)

    assert solution.status in ("optimal", "feasible")
    assert violations(problem, solution.lessons) == []


def test_demo_school_is_solved_without_violations():
    problem = Problem.model_validate(demo_payload())

    solution = solve(problem)

    assert solution.status in ("optimal", "feasible")
    assert len(solution.lessons) == 26
    assert violations(problem, solution.lessons) == []
    # Marta no está disponible el viernes.
    assert all(l.day != 5 for l in solution.lessons if l.teacher_id == "t3")


def test_solver_picks_the_only_available_candidate():
    payload = tiny_payload()
    payload["teachers"] = [
        {"id": "t1", "unavailable": {"1": ["*"], "2": ["*"]}},
        {"id": "t2"},
        {"id": "t3"},
    ]
    payload["requirements"][0]["teacher_ids"] = ["t3"]
    payload["requirements"][1]["teacher_ids"] = ["t1", "t2"]

    problem = Problem.model_validate(payload)
    solution = solve(problem)

    assert solution.status in ("optimal", "feasible")
    assert {l.teacher_id for l in solution.lessons if l.requirement_id == "esp"} == {"t2"}


def test_same_teacher_cannot_serve_two_groups_in_one_block():
    payload = tiny_payload()
    payload["days"] = [1]
    payload["groups"] = [{"id": "g1"}, {"id": "g2"}]
    payload["requirements"] = [
        {"id": "a", "group_id": "g1", "subject_id": "s", "periods_per_week": 4, "max_per_day": 4, "teacher_ids": ["t1"]},
        {"id": "b", "group_id": "g2", "subject_id": "s", "periods_per_week": 4, "max_per_day": 4, "teacher_ids": ["t1"]},
    ]

    solution = solve(Problem.model_validate(payload))

    # 8 horas del mismo docente en 4 bloques: imposible aunque cada grupo quepa.
    assert solution.status == "infeasible"


def test_requirements_sharing_a_teacher_key_get_the_same_teacher():
    payload = tiny_payload()
    payload["groups"] = [{"id": "g1"}, {"id": "g2"}]
    payload["teachers"] = [{"id": "t1"}, {"id": "t2"}]
    payload["requirements"] = [
        {"id": "a", "group_id": "g1", "subject_id": "s", "periods_per_week": 2, "max_per_day": 1,
         "teacher_ids": ["t1", "t2"], "teacher_key": "oferta-1"},
        {"id": "b", "group_id": "g2", "subject_id": "s", "periods_per_week": 2, "max_per_day": 1,
         "teacher_ids": ["t1", "t2"], "teacher_key": "oferta-1"},
    ]

    problem = Problem.model_validate(payload)
    solution = solve(problem)

    assert solution.status in ("optimal", "feasible")
    assert len({lesson.teacher_id for lesson in solution.lessons}) == 1
    assert violations(problem, solution.lessons) == []
