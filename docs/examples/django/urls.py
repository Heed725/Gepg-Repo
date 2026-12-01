from django.urls import path

from .views import callback

urlpatterns = [
    path("gepg/bill/", callback, {"message_type": "gepgBillSubResp"}),
    path("gepg/payment/", callback, {"message_type": "gepgPmtSpInfo"}),
    path("gepg/reconciliation/", callback, {"message_type": "gepgSpReconcResp"}),
]
