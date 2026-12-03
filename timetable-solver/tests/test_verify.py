from solver.verify import metrics, violations
from tests.factories import tiny_lessons, tiny_problem


def test_a_valid_schedule_has_no_violations():
    assert violations(tiny_problem(), tiny_lessons()) == []


def test_metrics_count_repeats_and_gaps():
    result = metrics(tiny_problem(), tiny_lessons())

    assert result == {"same_day_repeats": 1, "teacher_gaps": 0, "group_gaps": 1}


def test_group_with_two_lessons_at_once_is_reported():
    lessons = tiny_lessons()
    lessons[3] = lessons[3].model_copy(update={"day": 1, "block_id": "b1"})

    found = violations(tiny_problem(), lessons)

    assert any("2 clases a la vez" in message for message in found)


def test_missing_hours_are_reported():
    found = violations(tiny_problem(), tiny_lessons()[:-1])

    assert any("esp: tiene 1 horas y necesita 2" in message for message in found)


def test_unavailable_teacher_is_reported():
    problem = tiny_problem(teachers=[{"id": "t1", "unavailable": {"2": ["b1"]}}, {"id": "t2"}])

    found = violations(problem, tiny_lessons())

    assert any("t1 no está disponible el día 2 en b1" in message for message in found)


def test_break_block_cannot_hold_a_lesson():
    lessons = tiny_lessons()
    lessons[4] = lessons[4].model_copy(update={"block_id": "r1"})

    found = violations(tiny_problem(), lessons)

    assert any("no es un bloque de clase" in message for message in found)


def test_daily_cap_is_reported():
    lessons = tiny_lessons()
    lessons[2] = lessons[2].model_copy(update={"day": 1, "block_id": "b4"})

    found = violations(tiny_problem(), lessons)

    assert any("mat: 3 horas el día 1" in message for message in found)


def test_missing_double_block_is_reported():
    lessons = tiny_lessons()
    lessons[1] = lessons[1].model_copy(update={"day": 2, "block_id": "b4"})

    found = violations(tiny_problem(), lessons)

    assert any("dobles" in message for message in found)


def test_teacher_in_two_groups_at_once_is_reported():
    payload_teachers = [{"id": "t1"}, {"id": "t2"}]
    problem = tiny_problem(
        teachers=payload_teachers,
        groups=[{"id": "g1"}, {"id": "g2"}],
        requirements=[
            {"id": "a", "group_id": "g1", "subject_id": "s", "periods_per_week": 1, "teacher_ids": ["t1"]},
            {"id": "b", "group_id": "g2", "subject_id": "s", "periods_per_week": 1, "teacher_ids": ["t1"]},
        ],
    )
    from solver.schema import Lesson

    lessons = [
        Lesson(requirement_id="a", group_id="g1", subject_id="s", teacher_id="t1", day=1, block_id="b1"),
        Lesson(requirement_id="b", group_id="g2", subject_id="s", teacher_id="t1", day=1, block_id="b1"),
    ]

    found = violations(problem, lessons)

    assert any("está en 2 grupos a la vez" in message for message in found)


def test_two_teachers_under_one_teacher_key_are_reported():
    problem = tiny_problem(
        requirements=[
            {"id": "a", "group_id": "g1", "subject_id": "s", "periods_per_week": 1,
             "teacher_ids": ["t1", "t2"], "teacher_key": "k"},
            {"id": "b", "group_id": "g1", "subject_id": "s", "periods_per_week": 1,
             "teacher_ids": ["t1", "t2"], "teacher_key": "k"},
        ],
    )
    from solver.schema import Lesson

    lessons = [
        Lesson(requirement_id="a", group_id="g1", subject_id="s", teacher_id="t1", day=1, block_id="b1"),
        Lesson(requirement_id="b", group_id="g1", subject_id="s", teacher_id="t2", day=1, block_id="b2"),
    ]

    assert any("teacher_key k" in message for message in violations(problem, lessons))
