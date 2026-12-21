from typing import Any, Literal
from pydantic import BaseModel, Field


JobType = Literal["text", "poster", "video", "voiceover", "subtitles", "resize"]


class JobSubmissionRequest(BaseModel):
    job_uuid: str
    business_uuid: str
    job_type: JobType
    idempotency_key: str
    callback_url: str
    provider: str | None = None
    payload: dict[str, Any] = Field(default_factory=dict)


class JobSubmissionResponse(BaseModel):
    job_uuid: str
    queue: str
    celery_task_id: str
    status: str = "queued"


class JobStatusResponse(BaseModel):
    celery_task_id: str
    state: str
    progress: int = 0
    result: dict[str, Any] | None = None
    error: str | None = None
