from importlib.util import find_spec

import pytest

from app import create_app
from tests.factories import tiny_payload

HAS_ORTOOLS = find_spec("ortools") is not None


@pytest.fixture
def client(monkeypatch):
    monkeypatch.delenv("SOLVER_TOKEN", raising=False)

    return create_app().test_client()


def test_health(client):
    assert client.get("/health").get_json() == {"status": "ok"}


def test_body_must_be_json(client):
    assert client.post("/solve", data="no es json").status_code == 400


def test_invalid_payload_returns_422_with_details(client):
    payload = tiny_payload()
    payload["requirements"][0]["teacher_ids"] = ["nadie"]

    response = client.post("/solve", json=payload)

    assert response.status_code == 422
    assert "docente desconocido" in response.get_data(as_text=True)


def test_token_is_required_when_configured(monkeypatch):
    monkeypatch.setenv("SOLVER_TOKEN", "secreto")
    client = create_app().test_client()

    assert client.post("/solve", json=tiny_payload()).status_code == 401
    assert client.post("/solve", json=tiny_payload(), headers={"Authorization": "Bearer otro"}).status_code == 401


def test_impossible_problem_is_answered_without_solving(client):
    payload = tiny_payload()
    payload["teachers"][0]["max_per_week"] = 2

    body = client.post("/solve", json=payload).get_json()

    assert body["status"] == "infeasible"
    assert any("Ana" in message for message in body["diagnostics"])


@pytest.mark.skipif(HAS_ORTOOLS, reason="solo aplica cuando ortools falta")
def test_missing_ortools_returns_503(client):
    response = client.post("/solve", json=tiny_payload())

    assert response.status_code == 503


@pytest.mark.skipif(not HAS_ORTOOLS, reason="requiere ortools")
def test_solving_through_the_api(client):
    body = client.post("/solve", json=tiny_payload()).get_json()

    assert body["status"] in ("optimal", "feasible")
    assert len(body["lessons"]) == 5
