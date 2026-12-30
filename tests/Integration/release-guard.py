"""Offline tests with synthetic Compose data. No Docker daemon or network needed."""
import runpy
from copy import deepcopy
from pathlib import Path

check = runpy.run_path(str(Path(__file__).resolve().parents[2] / "scripts/check-release.py"))["check"]
site = "https://shop.example.test"
app = {"image": "larashop:latest", "environment": {
    "APP_URL": site, "DB_HOST": "db", "APP_ENV": "production", "APP_DEBUG": "false",
    "SESSION_SECURE_COOKIE": "true", "RUN_SEED": "false", "SEPAY_MODE": "disabled",
    "VNPAY_URL": "https://sandbox.vnpayment.vn/paymentv2/vpcpay.html",
}}
spec = {"name": "larashop", "services": {
    "app": {**app, "ports": [{"host_ip": "127.0.0.1", "target": 80, "published": "8080"}]},
    "scheduler": deepcopy(app), "db": {"image": "mariadb:10.11"}},
    "networks": {"default": {"name": "larashop_default"}},
    "volumes": {"db_data": {"name": "larashop_db_data"}}}
check(spec, deepcopy(spec), site)
cases = [
    ("name", "other"), ("services.db.ports", [{"target": 3306}]),
    ("services.app.ports", []), ("networks.default.external", True),
    ("volumes.db_data.name", "other_db"), ("services.app.environment.APP_DEBUG", "true"),
    ("services.app.environment.RUN_SEED", "true"), ("services.scheduler.environment.APP_KEY", "changed"),
    ("services.app.environment.SEPAY_MODE", "live"), ("services.app.environment.VNPAY_URL", site),
    ("services.app.environment.VNPAY_RETURN_URL", site + "/wrong"),
]
for path, value in cases:
    changed = deepcopy(spec)
    fields = path.split(".")
    node = changed
    for field in fields[:-1]:
        node = node[field]
    node[fields[-1]] = value
    try:
        check(spec, changed, site)
    except SystemExit:
        continue
    raise AssertionError(path)
print(f"PASS: 1 compatible release, {len(cases)} incompatible releases blocked")
