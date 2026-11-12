import { createClient } from '@supabase/supabase-js';
import dotenv from 'dotenv';
dotenv.config();

const supabase = createClient(process.env.VITE_SUPABASE_URL, process.env.SUPABASE_SERVICE_ROLE_KEY);

const seedSubmissions = [
  {
    id: 'sub-blr-2026-001',
    full_name: 'Dr. Arunkumar Physio',
    email: 'doctor_arun@sixscss.com',
    contact_number: '+91 98450 12345',
    department: 'Physiotherapy & Rehabilitation',
    position_job_title: 'Lead Consultant Physiotherapist',
    joining_date: '2026-01-15',
    gender: 'Male',
    dob: '1988-06-14',
    blood_group: 'B+',
    permanent_address: '14/B, Koramangala 4th Block',
    permanent_city: 'Bengaluru',
    permanent_state: 'Karnataka',
    permanent_postal_code: '560034',
    bank_name: 'HDFC Bank',
    account_number: '50100234567891',
    ifsc_code: 'HDFC0000123',
    pan_number: 'ABCPA1234F',
    emergency_contact_name: 'Lakshmi Arunkumar',
    emergency_contact_phone: '+91 98450 12346',
    emergency_contact_relation: 'Spouse',
    documents: ['Degree_Certificate.pdf', 'Medical_Council_Reg.pdf', 'Aadhaar_Card.pdf'],
    onboarded_at: '2026-01-15T09:30:00Z',
    onboarded_username: 'dr.arunkumar',
    initial_password: 'password123',
    onboarded_role: 'Specialist',
    onboarded_branch: 'Bengaluru - Main High Performance Centre'
  },
  {
    id: 'sub-blr-2026-002',
    full_name: 'Kavitha Raman',
    email: 'kavitha.physio@sixscss.com',
    contact_number: '+91 97421 98765',
    department: 'Physiotherapy & Rehabilitation',
    position_job_title: 'Junior Rehabilitation Specialist',
    joining_date: '2026-11-20',
    gender: 'Female',
    dob: '1996-09-22',
    blood_group: 'O+',
    permanent_address: '88, Indira Nagar 100ft Road',
    permanent_city: 'Bengaluru',
    permanent_state: 'Karnataka',
    permanent_postal_code: '560038',
    bank_name: 'State Bank of India',
    account_number: '30987654321',
    ifsc_code: 'SBIN0004567',
    pan_number: 'XYZPK5678G',
    emergency_contact_name: 'Ramanathan K',
    emergency_contact_phone: '+91 97421 98766',
    emergency_contact_relation: 'Father',
    documents: ['MPT_Certificate.pdf', 'ID_Proof.pdf'],
    onboarded_at: null,
    onboarded_username: null,
    initial_password: null,
    onboarded_role: null,
    onboarded_branch: null
  },
  {
    id: 'sub-mys-2026-003',
    full_name: 'Arjun Mehta',
    email: 'arjun.snc@sixscss.com',
    contact_number: '+91 99001 54321',
    department: 'Strength & Conditioning',
    position_job_title: 'Assistant Athletic Coach',
    joining_date: '2026-12-01',
    gender: 'Male',
    dob: '1994-03-11',
    blood_group: 'A+',
    permanent_address: '42, Gokulam 3rd Stage',
    permanent_city: 'Mysuru',
    permanent_state: 'Karnataka',
    permanent_postal_code: '570002',
    bank_name: 'ICICI Bank',
    account_number: '001201567890',
    ifsc_code: 'ICIC0000012',
    pan_number: 'MHTPA9012K',
    emergency_contact_name: 'Sunita Mehta',
    emergency_contact_phone: '+91 99001 54322',
    emergency_contact_relation: 'Mother',
    documents: ['CSCS_Certification.pdf', 'Resume.pdf'],
    onboarded_at: null,
    onboarded_username: null,
    initial_password: null,
    onboarded_role: null,
    onboarded_branch: null
  }
];

async function run() {
  const { data, error } = await supabase
    .from('joining_submissions')
    .upsert(seedSubmissions, { onConflict: 'id' })
    .select();

  if (error) {
    console.error('Error inserting seed submissions:', error);
  } else {
    console.log('Successfully inserted seed submissions count:', data.length);
  }

  const { data: allRows } = await supabase.from('joining_submissions').select('*');
  console.log('Total joining_submissions rows now in Supabase:', allRows?.length);
  console.log(JSON.stringify(allRows, null, 2));
}

run();
