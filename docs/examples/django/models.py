from django.db import models


class GepgInbox(models.Model):
    kind = models.CharField(max_length=32)
    reference = models.CharField(max_length=210)
    digest = models.CharField(max_length=64)
    payload = models.TextField()

    class Meta:
        constraints = [
            models.UniqueConstraint(fields=["kind", "reference"], name="unique_gepg_message")
        ]
