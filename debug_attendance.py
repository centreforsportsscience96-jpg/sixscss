import mysql.connector
import os

def load_env(path='.env'):
    if os.path.exists(path):
        with open(path) as f:
            for line in f:
                line = line.strip()
                if line and not line.startswith('#') and '=' in line:
                    k, v = line.split('=', 1)
                    os.environ.setdefault(k.strip(), v.strip().strip('"').strip("'"))

load_env()

try:
    conn = mysql.connector.connect(
        host=os.getenv("DB_HOST", "localhost"),
        user=os.getenv("DB_USER", "ilitmysport_admin"),
        password=os.getenv("DB_PASS", ""),
        database=os.getenv("DB_NAME", "ilitmysport_sportdb"),
        port=int(os.getenv("DB_PORT", 3306))
    )
    cursor = conn.cursor(dictionary=True)
    
    print("SPECIALIST ATTENDANCE LOG (latest 5):")
    cursor.execute("SELECT * FROM specialist_attendance_log ORDER BY id DESC LIMIT 5")
    for row in cursor.fetchall():
        print(row)
        
    print("\nSTAFF ATTENDANCE LOG (latest 5):")
    cursor.execute("SELECT * FROM staff_attendance_log ORDER BY id DESC LIMIT 5")
    for row in cursor.fetchall():
        print(row)
except Exception as e:
    print("Error:", e)
finally:
    if 'conn' in locals() and conn.is_connected():
        cursor.close()
        conn.close()
