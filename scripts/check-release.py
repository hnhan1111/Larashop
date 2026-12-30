"""Read-only Larashop release guard. Never print expanded Compose configuration."""
import json
from ipaddress import ip_address
import subprocess
import sys
from urllib.parse import urlsplit


def require(ok, reason):
    if not ok:
        raise SystemExit("STOP: " + reason)


def config(path):
    command = ["docker", "compose", "--project-name", "larashop", "--env-file",
               ".env.docker", "-f", path, "config", "--format", "json"]
    result = subprocess.run(command, capture_output=True, check=False)
    require(result.returncode == 0, "Compose validation failed")
    return json.loads(result.stdout)


def check(current, candidate, site):
    for spec in (current, candidate):
        require(spec.get("name") == "larashop", "wrong project")
        services = spec["services"]
        require(set(services) == {"app", "db", "scheduler"}, "unexpected services")
        require(not services["db"].get("ports"), "database port published")
        for kind in ("networks", "volumes"):
            for name, resource in spec.get(kind, {}).items():
                require(not resource.get("external") and resource.get("name") == "larashop_" + name,
                        "shared or nonstandard network or volume")
        require(services["app"]["environment"]["APP_URL"].rstrip("/") == site, "origin differs")
    for key in ("networks", "volumes"):
        require(current.get(key) == candidate.get(key), "network or volume changed")
    for name, new in candidate["services"].items():
        old = current["services"][name]
        for key in ("ports", "networks", "network_mode", "volumes", "container_name"):
            require(new.get(key) == old.get(key), name + " binding changed")
        if name == "db":
            require(new["image"] == old["image"], "database image changed")
            continue
        require(new["image"] == "larashop:latest", "unexpected application image")
        env = new["environment"]
        for key in ("APP_KEY", "DB_HOST", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD"):
            require(env.get(key) == old["environment"].get(key), "application identity changed")
        require(env.get("DB_HOST") == "db", "unexpected database host")
        require(env.get("APP_ENV") == "production" and env.get("APP_DEBUG") in ("false", "0")
                and env.get("RUN_SEED") in ("false", "0"), "debug, seed or unsafe application mode")
        require(env.get("SESSION_SECURE_COOKIE") in ("true", "1"), "HTTPS cookie required")
        require("*" not in env.get("TRUSTED_PROXIES", ""), "unrestricted proxy trust")
        require(env.get("SEPAY_MODE", "disabled") == "disabled", "live or simulated bank channel on shared host")
        gateway = urlsplit(env.get("VNPAY_URL", ""))
        require(gateway.scheme == "https" and gateway.hostname in ("sandbox.vnpayment.vn", "sandbox.vnpaytest.vn")
                and gateway.path == "/paymentv2/vpcpay.html", "not a recognized sandbox endpoint")
        require(env.get("VNPAY_RETURN_URL") in (None, "", site + "/payments/vnpay/return"), "return URL mismatch")
    ports = candidate["services"]["app"].get("ports", [])
    require(len(ports) == 1 and ports[0].get("host_ip"), "missing proxy binding")
    address = ip_address(ports[0]["host_ip"])
    require(address.is_private and not address.is_unspecified and not address.is_multicast,
            "app needs the existing private proxy binding")


if __name__ == "__main__":
    check(config("docker-compose.yml"), config(sys.argv[1]), sys.argv[2])
    print("Larashop Compose preflight passed")
