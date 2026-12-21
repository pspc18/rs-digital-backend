from celery.result import AsyncResult
from fastapi import APIRouter, Depends, HTTPException, status

from app.core.schemas import JobStatusResponse, JobSubmissionRequest, JobSubmissionResponse
from app.core.security import verify_internal_signature
from app.tasks.generation_tasks import process_generation_job
from app.workers.celery_app import celery_app

router = APIRouter()

QUEUE_MAP = {
    "text": "ai-text",
    "poster": "ai-image",
    "video": "ai-video",
    "voiceover": "ai-voice",
    "subtitles": "ai-voice",
    "resize": "media-processing",
}


@router.get("/health")
def health() -> dict[str, str]:
    return {"status": "healthy", "service": "rs-digital-ai"}


@router.post(
    "/internal/jobs",
    response_model=JobSubmissionResponse,
    dependencies=[Depends(verify_internal_signature)],
)
def submit_job(req: JobSubmissionRequest) -> JobSubmissionResponse:
    queue = QUEUE_MAP[req.job_type]
    try:
        task = process_generation_job.apply_async(
            args=[req.model_dump()],
            queue=queue,
            task_id=req.job_uuid,
        )
    except Exception as exc:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail=f"Celery broker dispatch failed: {type(exc).__name__}: {exc}",
        ) from exc

    return JobSubmissionResponse(
        job_uuid=req.job_uuid,
        queue=queue,
        celery_task_id=task.id,
        status="queued",
    )


@router.get(
    "/internal/jobs/{job_id}",
    response_model=JobStatusResponse,
    dependencies=[Depends(verify_internal_signature)],
)
def get_job_status(job_id: str) -> JobStatusResponse:
    res = AsyncResult(job_id, app=celery_app)
    if res.state == "SUCCESS":
        return JobStatusResponse(celery_task_id=job_id, state=res.state, progress=100, result=res.result)
    if res.state == "FAILURE":
        return JobStatusResponse(celery_task_id=job_id, state=res.state, progress=0, error=str(res.info))
    return JobStatusResponse(celery_task_id=job_id, state=res.state, progress=10 if res.state == "STARTED" else 0)
