const fs = require('fs');
const path = require('path');
const sidebars = [
  'super_admin_sidebar.php',
  'admin_sidebar.php',
  'centre_head_context_sidebar.php',
  'director_sidebar.php',
  'specialist_sidebar.php',
  'it_sidebar.php',
  'accountant_sidebar.php',
  'intern_sidebar.php',
  'internship_coordinator_sidebar.php'
];

sidebars.forEach(s => {
  const p = path.join('legacy-php/includes', s);
  if (!fs.existsSync(p)) return;
  const content = fs.readFileSync(p, 'utf8');
  console.log('\n==============================');
  console.log('=== ' + s + ' ===');
  console.log('==============================');
  
  // Extract all lines that look like links or nav calls
  const lines = content.split('\n');
  lines.forEach((line, idx) => {
    const trimmed = line.trim();
    if (trimmed.includes('.php') && (trimmed.includes('href=') || trimmed.includes('_link(') || trimmed.includes('_tab('))) {
      console.log(`L${idx+1}: ${trimmed}`);
    }
  });
});

