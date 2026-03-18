<?php
require_once __DIR__ . '/includes/session_init.php';

// 1. Security Check: Kick them out if they didn't log in
if (!isset($_SESSION['is_admin'])) {
    header("Location: admin_login.php");
    exit;
}

// 2. Database Connection
$servername = "localhost";
$username = "ilitmysport_admin"; 
$password = "CSSsixs@123"; // <--- PASTE YOUR DB PASSWORD HERE
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// 3. Get the Data
$sql = "SELECT * FROM registrations ORDER BY reg_date DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html>
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Admin Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>

        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased p-10 relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


<div class="max-w-6xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold text-gray-800">Athlete Database</h1>
        <a href="admin_login.php" class="bg-red-500 text-white px-4 py-2 rounded hover:bg-red-600">Logout</a>
    </div>

    <div class="bg-white shadow-md rounded my-6 overflow-x-auto">
        <table class="min-w-full table-auto">
            <thead>
                <tr class="bg-gray-200 text-gray-600 uppercase text-sm leading-normal">
                    <th class="py-3 px-6 text-left">ID</th>
                    <th class="py-3 px-6 text-left">Name</th>
                    <th class="py-3 px-6 text-left">Role</th>
                    <th class="py-3 px-6 text-left">Phone</th>
                    <th class="py-3 px-6 text-left">Email</th>
                    <th class="py-3 px-6 text-left">Date</th>
                </tr>
            </thead>
            <tbody class="text-gray-600 text-sm font-light">
                <?php
                if ($result->num_rows > 0) {
                    while($row = $result->fetch_assoc()) {
                        echo "<tr class='border-b border-gray-200 hover:bg-gray-100'>";
                        echo "<td class='py-3 px-6'>" . $row["id"] . "</td>";
                        echo "<td class='py-3 px-6 font-bold'>" . $row["full_name"] . "</td>";
                        
                        // Badge color based on category
                        $badgeColor = 'bg-gray-200 text-gray-600';
                        if($row["category"] == 'athlete') $badgeColor = 'bg-green-200 text-green-600';
                        if($row["category"] == 'intern') $badgeColor = 'bg-blue-200 text-blue-600';
                        
                        echo "<td class='py-3 px-6'><span class='$badgeColor py-1 px-3 rounded-full text-xs'>" . $row["category"] . "</span></td>";
                        echo "<td class='py-3 px-6'>" . $row["phone"] . "</td>";
                        echo "<td class='py-3 px-6'>" . $row["email"] . "</td>";
                        echo "<td class='py-3 px-6'>" . $row["reg_date"] . "</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='6' class='text-center py-4'>No registrations found yet.</td></tr>";
                }
                $conn->close();
                ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
