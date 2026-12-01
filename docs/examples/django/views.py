import xml.etree.ElementTree as ET

from django.core.exceptions import RequestDataTooBig
from django.db import transaction
from django.http import HttpResponse
from django.views.decorators.csrf import csrf_exempt
from django.views.decorators.http import require_POST

from .gepg import LIMIT, handle_callback
from .models import GepgInbox


def store(kind, reference, digest, payload):
    with transaction.atomic(durable=True):
        row, _ = GepgInbox.objects.get_or_create(
            kind=kind, reference=reference, defaults={"digest": digest, "payload": payload}
        )
        return row.digest == digest


@csrf_exempt
@require_POST
@transaction.non_atomic_requests
def callback(request, message_type):
    if request.content_type not in {"application/xml", "text/xml"}:
        return HttpResponse(status=415)
    try:
        raw = request.body
    except RequestDataTooBig:
        return HttpResponse(status=413)
    if len(raw) > LIMIT:
        return HttpResponse(status=413)
    try:
        ack = handle_callback(raw, message_type, store)
    except (ValueError, ET.ParseError):
        return HttpResponse(status=400)
    return HttpResponse(ack, content_type="application/xml")
