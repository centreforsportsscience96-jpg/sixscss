import mysql.connector

try:
    conn = mysql.connector.connect(
        host="127.0.0.1",
        user="ilitmysport_admin",
        password="CSSsixs@123",
        database="ilitmysport_sportdb"
    )
    cursor = conn.cursor(dictionary=True)
    cursor.execute("""
        SELECT u.id AS user_id, u.full_name, sa.start_ts AS sa_start, spa.start_ts AS spa_start,
        COALESCE((SELECT s.role FROM staff s WHERE s.user_id = u.id AND s.role != '' LIMIT 1), u.role) AS role
        FROM users u
        LEFT JOIN staff_attendance sa ON sa.user_id = u.id AND sa.attendance_date = '2026-07-06'
        LEFT JOIN specialist_attendance spa ON spa.user_id = u.id AND spa.attendance_date = '2026-07-06'
        WHERE u.id IN (119, 120, 121, 118, 1, 6)
    """)
    for row in cursor.fetchall():
        print(row)
except Exception as e:
    print("Error:", e)
finally:
    if 'conn' in locals() and conn.is_connected():
        cursor.close()
        conn.close()
