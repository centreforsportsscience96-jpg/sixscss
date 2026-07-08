import mysql.connector

try:
    conn = mysql.connector.connect(
        host="localhost",
        user="ilitmysport_admin",
        password="CSSsixs@123",
        database="ilitmysport_sportdb"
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
