"""API HTTP del solver. Laravel envía el problema y recibe el horario resuelto."""

from __future__ import annotations

import hmac
import json
import os

from flask import Flask, jsonify, request
from pydantic import ValidationError

from solver.precheck import precheck
from solver.schema import Problem, Solution


def create_app() -> Flask:
    app = Flask(__name__)

    @app.get("/health")
    def health():
        return {"status": "ok"}

    @app.post("/solve")
    def solve_route():
        token = os.environ.get("SOLVER_TOKEN")
        if token and not hmac.compare_digest(request.headers.get("Authorization", ""), f"Bearer {token}"):
            return jsonify(error="no autorizado"), 401

        payload = request.get_json(silent=True)
        if payload is None:
            return jsonify(error="se esperaba un cuerpo JSON"), 400

        try:
            problem = Problem.model_validate(payload)
        except ValidationError as exc:
            detail = json.loads(exc.json(include_url=False, include_context=False, include_input=False))
            return jsonify(error="datos inválidos", detail=detail), 422

        problems = precheck(problem)
        if problems:
            return jsonify(Solution(status="infeasible", diagnostics=problems).model_dump())

        try:
            from solver.model import solve

            solution = solve(problem)
        except ModuleNotFoundError as exc:
            if (exc.name or "").startswith("ortools"):
                return jsonify(error="ortools no está instalado en el servicio"), 503
            raise

        return jsonify(solution.model_dump())

    return app


app = create_app()
