import os
from typing import Any
import boto3
from botocore.config import Config

from app.core.config import settings


class StorageService:
    def __init__(self) -> None:
        self._enabled = bool(settings.aws_access_key_id and settings.aws_secret_access_key)
        if self._enabled:
            self._client = boto3.client(
                "s3",
                endpoint_url=settings.aws_endpoint or None,
                aws_access_key_id=settings.aws_access_key_id,
                aws_secret_access_key=settings.aws_secret_access_key,
                region_name=settings.aws_default_region,
                config=Config(s3={"addressing_style": "path"}),
            )
        else:
            self._client = None

    def upload_file(self, local_path: str, object_key: str, content_type: str) -> dict[str, Any]:
        size_bytes = os.path.getsize(local_path)
        if not self._enabled or self._client is None:
            return {
                "disk": "local",
                "path": local_path,
                "size_bytes": size_bytes,
                "mime_type": content_type,
            }

        self._client.upload_file(
            local_path,
            settings.aws_bucket,
            object_key,
            ExtraArgs={"ContentType": content_type},
        )
        return {
            "disk": "s3",
            "path": object_key,
            "size_bytes": size_bytes,
            "mime_type": content_type,
        }
