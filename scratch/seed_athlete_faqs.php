<?php
require_once dirname(__DIR__) . '/config/db.php';
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$faqs = [
    ["How do I join as an athlete?", "You can join by registering as a new athlete or logging in if you already have an account."],
    ["What happens after I register?", "You are added to the system and placed in the front desk queue for further processing."],
    ["Will I receive a confirmation after registering?", "Yes, you will receive a confirmation once your registration is successful."],
    ["Who will assist me after registration?", "A counsellor will be assigned to guide you through the next steps."],
    ["Do I need to register before booking sessions?", "Yes, registration is required to access any services."],
    ["Can I access the system without registration?", "No, you must be registered to use the system."],
    ["What is the purpose of counselling?", "Counselling helps understand your needs, goals, and condition."],
    ["What happens during counselling?", "The counsellor evaluates your requirements and fills an assessment form."],
    ["How is my treatment plan decided?", "Based on your assessment, you are referred to the appropriate department."],
    ["Which departments are available?", "Sports Science, Physiotherapy, and Strength & Conditioning (S&C)."],
    ["Will I be assigned a specialist?", "Yes, after referral, a specialist is assigned to you."],
    ["Can my department change later?", "Yes, it can be updated based on your progress or reassessment."],
    ["Do I need to enroll in a package?", "You can choose to enroll in a package or continue without one."],
    ["What happens if I enroll in a package?", "You proceed with payment and get access to your dashboard."],
    ["What happens after payment is completed?", "Your login credentials are sent and your package becomes active."],
    ["What if I choose not to enroll in a package?", "A new plan may be suggested or services may be discontinued."],
    ["Can I start using the system before payment?", "No, full access is given only after activation/payment."],
    ["Will my session details be visible after payment?", "Yes, your package details and sessions will be shown in your dashboard."],
    ["What can I do on my dashboard?", "You can view your profile, book sessions, upload documents, and check reports."],
    ["Can I track my session usage?", "Yes, you can see completed and remaining sessions."],
    ["Can I upload documents?", "Yes, documents can be uploaded anytime."],
    ["Can I view my reports?", "Yes, all reports uploaded by specialists are available."],
    ["Is my progress visible on the dashboard?", "Yes, your reports and session tracking reflect your progress."],
    ["How do I book a session?", "You can book sessions through the booking section in your dashboard."],
    ["Can I select my preferred time slot?", "Yes, based on availability."],
    ["Are there any rules for booking sessions?", "Yes, bookings must follow system scheduling rules."],
    ["What is the booking rule?", "You must book your session at least 10 minutes before the session scheduled just before yours starts (X-1-10 Rule)."],
    ["Why was my booking rejected?", "The selected slot may not meet the required time gap or may not be available."],
    ["Can I book multiple sessions?", "Yes, as long as you have available sessions."],
    ["Does session duration vary?", "Yes, depending on the department assigned (e.g., Physio vs. S&C)."],
    ["What happens when I attend a session?", "The session is marked as completed."],
    ["What happens after session completion?", "The specialist uploads your report to the system."],
    ["Where can I see my session updates?", "In your dashboard under reports and session tracking."],
    ["How can I cancel a session?", "You can cancel through your dashboard."],
    ["Is there a rule for cancelling sessions?", "Yes, cancellations must follow the system policy."],
    ["What is the cancellation rule?", "You must cancel your session at least 20 minutes before the session scheduled just before yours starts to avoid losing it (X-1-20 Rule)."],
    ["What happens if I cancel late?", "The session will be counted as used."],
    ["What happens if I miss a session?", "It will be treated as a no-show and counted as used."],
    ["Will I lose a session if I cancel properly?", "No, if cancelled within the allowed time, it will not be deducted."],
    ["Can I rebook after cancelling?", "Yes, you can book another session based on availability."],
    ["How do I check my remaining sessions?", "Through the session contour dashboard."],
    ["What does the session contour show?", "It shows sessions completed and sessions remaining."],
    ["Does the system automatically update sessions?", "Yes, it updates after every session or cancellation."],
    ["Who conducts my sessions?", "A specialist assigned to your department."],
    ["Who updates my reports?", "The specialist after each session."],
    ["When are reports available?", "Immediately after session completion."],
    ["Can I track my progress through reports?", "Yes, reports reflect your progress over time."],
    ["What happens when all my sessions are used?", "You may need to renew or choose a new plan."],
    ["Can I continue after my package ends?", "Yes, by enrolling in a new package or plan."],
    ["Who should I contact for help?", "You can contact the front desk for any support."]
];

$roles = [
    ["Athlete (New & Existing)", "The primary client and end-user traversing the facility's clinical and performance pathways.\n\nWhat they can do:\nRegister: Complete the new athlete registration to enter the Front Desk Queue.\nMake Decisions: Choose to enroll in service packages or standalone plans and complete payments (Pay Now/Pay Later).\nManage Dashboard: Access the Athlete Dashboard to View Profile, Upload Documents, View Reports, and monitor their Session Count.\nBook Appointments: Directly book or cancel appointments if they possess an active package, or submit booking requests for ad-hoc sessions.\nContinuation: Make end-of-package decisions to Renew, Upgrade, Shift Departments, or Terminate Service.\nRestriction: If they do not have an active package, they cannot directly block a specialist's calendar; their booking request must first go to the HOD for approval and assignment."],
    ["Counsellor", "The initial point of contact for clinical intake and package assignment.\n\nWhat they can do:\nIntake: Fill out the Feedback/Assessment form for new athletes.\nAssess: Understand the athlete's specific goals, issues, and performance needs.\nAssign & Refer: Select a suitable service package and refer the athlete to the appropriate overarching department (Sports Science Engine, Physiotherapy, or S&C).\nRestriction: They refer the athlete to a department, but they do not assign the specific Specialist or manage the final scheduling approval (that is the HOD's responsibility)."],
    ["HOD (Head of Department)", "The clinical leader responsible for departmental oversight and direct athlete-to-specialist mapping.\n\nWhat they can do:\nApprove Bookings: Review and approve regular/ad-hoc appointment booking requests for athletes without active packages.\nAssign Specialists: Manually assign an athlete to a specific Specialist following an ad-hoc booking request.\nTrack Assignment: Formally assign fully onboarded athletes to a primary clinical or performance track, which establishes the rules for their session scheduling and evaluation tracking."],
    ["Specialist", "The clinical or performance professional conducting the scheduled sessions.\n\nWhat they can do:\nExecute Sessions: Conduct scheduled appointments with the athletes.\nDocument Progress: Enter performance, medical, or training reports into the system post-session.\nPlan Continuity: Utilize the Session Contour Dashboard to track an athlete's remaining sessions to properly plan treatment or training cycles.\nRestriction: They do not manually block their own calendars for active package holders; the system automatically blocks their calendar when the athlete books a valid active session."],
    ["Front Desk", "The administrative staff handling queue management, payments, and client retention.\n\nWhat they can do:\nManage Queue: Receive the newly registered athletes into the Front Desk Queue.\nProcess Payments: Execute the \"Pay Now\" or \"Pay Later\" billing workflows for both packages and standalone services.\nForecast Renewals: Utilize the Session Contour Dashboard to track athlete session balances and anticipate/manage package renewals."]
];

echo "Cleaning up existing Athlete entries...\n";
$conn->query("DELETE FROM app_faq_roles WHERE target_role = 'Athlete'");

echo "Seeding FAQs...\n";
$stmt = $conn->prepare("INSERT INTO app_faq_roles (target_role, item_type, title, content, sort_order) VALUES ('Athlete', 'FAQ', ?, ?, ?)");
$s = 1;
foreach ($faqs as $f) {
    $stmt->bind_param("ssi", $f[0], $f[1], $s);
    $stmt->execute();
    $s++;
}
$stmt->close();

echo "Seeding Roles...\n";
$stmt = $conn->prepare("INSERT INTO app_faq_roles (target_role, item_type, title, content, sort_order) VALUES ('Athlete', 'ROLE', ?, ?, ?)");
$s = 1;
foreach ($roles as $r) {
    $stmt->bind_param("ssi", $r[0], $r[1], $s);
    $stmt->execute();
    $s++;
}
$stmt->close();

echo "Seed complete!\n";
$conn->close();
?>
