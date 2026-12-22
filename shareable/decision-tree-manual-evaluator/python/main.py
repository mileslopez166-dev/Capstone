import os
import secrets

from fastapi import FastAPI, Header, HTTPException
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field

from evaluator import DatasetError, evaluate_csv

app = FastAPI(title="Manual Decision Tree Evaluator", docs_url=None, redoc_url=None)


class EvaluationRequest(BaseModel):
    csv_text: str = Field(min_length=1, max_length=2 * 1024 * 1024)
    feature_columns: list[str] = Field(min_length=1, max_length=20)
    target_column: str = Field(default="proficiency_label", min_length=1, max_length=100)
    group_column: str | None = Field(default=None, max_length=100)
    test_size: float = Field(default=.2, ge=.1, le=.4)
    max_depth: int = Field(default=3, ge=1, le=20)
    min_samples_leaf: int = Field(default=1, ge=1, le=50)


@app.exception_handler(RequestValidationError)
async def invalid_request(request, exc):
    # Do not echo uploaded CSV contents in validation errors.
    details = [f"{'.'.join(str(part) for part in error['loc'])}: {error['msg']}" for error in exc.errors()]
    return JSONResponse(status_code=422, content={"detail": "; ".join(details)})


@app.get("/health")
def health():
    return {"status": "ok", "algorithm": "Decision Tree", "admin_enabled": bool(os.getenv("DT_EVALUATION_TOKEN"))}


@app.post("/evaluate")
def evaluate(payload: EvaluationRequest, x_evaluation_token: str | None = Header(default=None)):
    expected = os.getenv("DT_EVALUATION_TOKEN", "")
    if not expected:
        raise HTTPException(503, "Set DT_EVALUATION_TOKEN in the Python service environment first.")
    if not x_evaluation_token or not secrets.compare_digest(expected, x_evaluation_token):
        raise HTTPException(403, "Invalid evaluation token.")
    try:
        return evaluate_csv(
            payload.csv_text, [value.strip() for value in payload.feature_columns],
            target=payload.target_column.strip(), group=(payload.group_column or "").strip() or None,
            test_size=payload.test_size, max_depth=payload.max_depth,
            min_samples_leaf=payload.min_samples_leaf,
        )
    except DatasetError as exc:
        raise HTTPException(422, str(exc)) from exc
