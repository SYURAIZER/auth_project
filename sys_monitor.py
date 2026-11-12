import psutil
import json
import urllib.request
import time
import platform
import os

def get_sys_info():
    try:
        # 1. CPU
        cpu_percent = psutil.cpu_percent(interval=0.3)
        cpu_cores_phys = psutil.cpu_count(logical=False)
        cpu_cores_log = psutil.cpu_count(logical=True)
        cpu_freq = psutil.cpu_freq()
        cpu_name = platform.processor() or "Неизвестно"

        # 2. RAM
        ram = psutil.virtual_memory()
        
        # 3. Диск
        disk = psutil.disk_usage('/')
        disk_io = psutil.disk_io_counters()

        # 4. Сеть
        net = psutil.net_io_counters()
        download_mbps = "Блокировка"
        try:
            test_url = "https://speed.cloudflare.com/__down?bytes=5000000" # 5 МБ
            start_time = time.time()
            req = urllib.request.Request(test_url, headers={'User-Agent': 'Mozilla/5.0'})
            with urllib.request.urlopen(req, timeout=4) as response:
                data = response.read()
            duration = time.time() - start_time
            if duration > 0:
                download_mbps = round(((len(data) * 8) / duration) / 1_000_000, 2)
        except:
            pass

        # 5. Uptime / Load
        uptime_seconds = time.time() - psutil.boot_time()
        uptime_str = f"{int(uptime_seconds // 3600)}ч {int((uptime_seconds % 3600) // 60)}м"
        load1, load5, load15 = os.getloadavg()
        
        # 6. Вместимость
        max_users = int((ram.available / 1024**2) / 50)

        # --- ФОРМИРУЕМ ОТВЕТ ---
        result = {
            "status": "success",
            "cpu": {
                "percent": cpu_percent, "cores_phys": cpu_cores_phys, "cores_log": cpu_cores_log,
                "name": cpu_name, "freq": f"{int(cpu_freq.current)} МГц" if cpu_freq else "Н/Д"
            },
            "ram": {
                "total": round(ram.total / 1024**3, 2), "used": round(ram.used / 1024**3, 2), "percent": ram.percent,
                "free": round(ram.available / 1024**3, 2), "cached": round(ram.cached / 1024**3, 2) if hasattr(ram, 'cached') else 0
            },
            "disk": {
                "free": round(disk.free / 1024**3, 2), "total": round(disk.total / 1024**3, 2), "percent": disk.percent,
                "read_mb": round(disk_io.read_bytes / 1024**2, 2) if disk_io else 0,
                "write_mb": round(disk_io.write_bytes / 1024**2, 2) if disk_io else 0
            },
            "network": {
                "download": download_mbps,
                "sent_mb": round(net.bytes_sent / 1024**2, 2),
                "recv_mb": round(net.bytes_recv / 1024**2, 2)
            },
            "processes": len(psutil.pids()),
            "uptime": uptime_str,
            "load_avg": f"{load1:.2f}, {load5:.2f}, {load15:.2f}",
            "os": {"name": f"{platform.system()} {platform.release()}", "arch": platform.machine()},
            "max_users": max_users
        }
        print(json.dumps(result))

    except Exception as e:
        print(json.dumps({"status": "error", "message": str(e)}))

if __name__ == "__main__":
    get_sys_info()