<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coach & Professional Profile Registration</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2563eb;
            --primary-hover: #1d4ed8;
            --secondary-color: #64748b;
            --bg-color: #f8fafc;
            --card-bg: #ffffff;
            --text-main: #1e293b;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --input-focus: #3b82f6;
            --error-color: #ef4444;
            --success-color: #22c55e;
            --radius: 12px;
            --shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background-color: var(--bg-color);
            color: var(--text-main);
            line-height: 1.5;
            padding: 1rem;
            min-height: 100vh;
        }

        .form-container {
            max-width: 900px;
            margin: 2rem auto;
            background: var(--card-bg);
            padding: 2.5rem;
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
        }

        header {
            text-align: center;
            margin-bottom: 3rem;
        }

        h2 {
            font-size: 1.875rem;
            font-weight: 700;
            color: var(--text-main);
            letter-spacing: -0.025em;
            margin-bottom: 0.5rem;
        }

        .header-divider {
            height: 4px;
            width: 60px;
            background: var(--primary-color);
            margin: 0.75rem auto;
            border-radius: 2px;
        }

        fieldset {
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            padding: 1.5rem;
            margin-bottom: 2rem;
            background-color: #ffffff;
            transition: border-color 0.2s;
        }

        fieldset:focus-within {
            border-color: var(--primary-color);
        }

        legend {
            font-weight: 600;
            color: var(--primary-color);
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 0 0.75rem;
            background: #fff;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.25rem;
            margin-bottom: 1.25rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        label {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--text-main);
        }

        input[type="text"],
        input[type="email"],
        input[type="tel"],
        input[type="number"],
        input[type="date"],
        select,
        textarea {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.95rem;
            color: var(--text-main);
            background-color: #fff;
            transition: all 0.2s;
            outline: none;
        }

        input:focus, select:focus, textarea:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        input:read-only {
            background-color: #f1f5f9;
            cursor: not-allowed;
        }

        textarea {
            resize: vertical;
            min-height: 100px;
        }

        .radio-group, .checkbox-group {
            display: flex;
            gap: 1.25rem;
            padding: 0.5rem 0;
            flex-wrap: wrap;
        }

        .radio-group label, .checkbox-group label {
            font-weight: 400;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            font-size: 0.95rem;
        }

        input[type="radio"], input[type="checkbox"] {
            width: 1.125rem;
            height: 1.125rem;
            accent-color: var(--primary-color);
            cursor: pointer;
        }

        .help-text {
            font-size: 0.75rem;
            color: var(--text-muted);
            margin-top: 0.25rem;
        }

        .submit-btn {
            background-color: var(--primary-color);
            color: white;
            padding: 1rem 2rem;
            border: none;
            border-radius: var(--radius);
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            width: 100%;
            transition: all 0.2s;
            margin-top: 1rem;
            box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);
        }

        .submit-btn:hover {
            background-color: var(--primary-hover);
            transform: translateY(-1px);
            box-shadow: 0 10px 15px -3px rgba(37, 99, 235, 0.2);
        }

        .submit-btn:active {
            transform: translateY(0);
        }

        /* Mobile Adjustments */
        @media (max-width: 640px) {
            body {
                padding: 0;
            }
            .form-container {
                margin: 0;
                border-radius: 0;
                padding: 1.5rem;
            }
            h2 {
                font-size: 1.5rem;
            }
            .form-row {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            fieldset {
                padding: 1.25rem 1rem;
            }
            .radio-group, .checkbox-group {
                flex-direction: column;
                gap: 0.75rem;
            }
        }

        /* Utility classes */
        .mb-2 { margin-bottom: 0.5rem; }
        .mb-4 { margin-bottom: 1rem; }
        .hidden { display: none; }
    </style>
</head>

<body>
<div class="form-container">
    <header>
        <h2>Coach & Professional Profile Registration</h2>
        <div class="header-divider"></div>
        <p style="color: var(--text-muted); font-size: 0.875rem;">Complete your registration to join our professional coaching network.</p>
    </header>
    <form action="api_submit_coach_registration.php" method="POST">

        <fieldset>
            <legend>1. Basic Personal Identifiers</legend>
            <div class="form-row">
                <div class="form-group">
                    <label for="firstName">First Name *</label>
                    <input type="text" id="firstName" name="firstName" required>
                </div>
                <div class="form-group">
                    <label for="middleName">Middle Name</label>
                    <input type="text" id="middleName" name="middleName">
                </div>
                <div class="form-group">
                    <label for="lastName">Last Name *</label>
                    <input type="text" id="lastName" name="lastName" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="dob">Date of Birth *</label>
                    <input type="date" id="dob" name="dob" required>
                </div>
                <div class="form-group">
                    <label for="age">Age</label>
                    <input type="number" id="age" name="age" min="16" max="100" readonly>
                </div>
            </div>

            <div class="form-group">
                <label>Gender *</label>
                <div class="radio-group">
                    <label><input type="radio" name="gender" value="Male" required> Male</label>
                    <label><input type="radio" name="gender" value="Female"> Female</label>
                    <label><input type="radio" name="gender" value="Other"> Other</label>
                    <label><input type="radio" name="gender" value="Prefer not to say"> Prefer not to say</label>
                </div>
                <input type="text" id="otherGenderText" name="otherGenderText" placeholder="Please specify gender" class="hidden" style="margin-top: 10px;">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="nationality">Nationality *</label>
                    <input type="text" id="nationality" name="nationality" required>
                </div>
                <div class="form-group">
                    <label for="language">Primary Language *</label>
                    <input type="text" id="language" name="language" required>
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>2. Contact Information</legend>
            <div class="form-row">
                <div class="form-group">
                    <label for="email">Primary Email Address *</label>
                    <input type="email" id="email" name="email" required>
                    <span class="help-text">Used for automated Biomechanics and SnC reports.</span>
                </div>
                <div class="form-group">
                    <label for="phone">Mobile Number *</label>
                    <input type="tel" id="phone" name="phone" required>
                </div>
            </div>

            <div class="form-group full-width">
                <label for="addressLine1">Work Address *</label>
                <input type="text" id="addressLine1" name="addressLine1" placeholder="Address Line 1" style="margin-bottom: 10px;" required>
                <input type="text" id="addressLine2" name="addressLine2" placeholder="Address Line 2" style="margin-bottom: 10px;">
                <input type="text" id="pin" name="pin" placeholder="PIN Code (Enter 6 digits to auto-fill)" style="margin-bottom: 10px;" maxlength="6" required>
                <div class="form-row">
                    <div class="form-group">
                        <input type="text" id="city" name="city" placeholder="City" required>
                    </div>
                    <div class="form-group">
                        <input type="text" id="state" name="state" placeholder="State" required>
                    </div>
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>3. Professional & Coaching Profile</legend>
            <div class="form-row">
                <div class="form-group">
                    <label for="sport">Primary Sport(s) *</label>
                    <input type="text" id="sport" name="sport" placeholder="e.g., Track & Field, Swimming" required>
                </div>
                <div class="form-group">
                    <label for="experience">Years of Experience *</label>
                    <input type="number" id="experience" name="experience" min="0" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="role">Coaching Specialization/Role *</label>
                    <select id="role" name="role" required>
                        <option value="" disabled selected>Select Role...</option>
                        <option value="Head Coach">Head Coach</option>
                        <option value="Assistant Coach">Assistant Coach</option>
                        <option value="Strength & Conditioning">Strength & Conditioning Coach</option>
                        <option value="Technical/Skills">Technical/Skills Coach</option>
                        <option value="Rehab Specialist">Rehab Specialist</option>
                        <option value="Other">Other</option>
                    </select>
                    <input type="text" id="otherRoleText" name="otherRoleText" placeholder="Please specify role" class="hidden" style="margin-top: 10px;">
                </div>
                <div class="form-group">
                    <label for="level">Coaching Level *</label>
                    <select id="level" name="level" required>
                        <option value="" disabled selected>Select Level...</option>
                        <option value="Elite/Professional">Elite/Professional</option>
                        <option value="National">National</option>
                        <option value="State">State</option>
                        <option value="Collegiate/University">Collegiate/University</option>
                        <option value="Youth/Academy">Youth/Academy</option>
                        <option value="Amateur">Amateur</option>
                    </select>
                </div>
            </div>

            <div class="form-group full-width">
                <label for="certifications">Certifications & Licenses</label>
                <textarea id="certifications" name="certifications" rows="3" placeholder="e.g., UEFA A License, CSCS, ASCA Level 2, NIS Diploma"></textarea>
            </div>
        </fieldset>

        <fieldset>
            <legend>4. Institutional Affiliation</legend>
            <div class="form-row">
                <div class="form-group">
                    <label for="club">Current Club / Team / Academy Name *</label>
                    <select id="club" name="club" required>
                        <option value="" disabled selected>Select Club/Academy...</option>
                        <option value="ROOTS Academy">ROOTS Academy</option>
                        <option value="Other">Other</option>
                    </select>
                    <input type="text" id="otherClubText" name="otherClubText" placeholder="Please specify club/team/academy" class="hidden" style="margin-top: 10px;">
                </div>
                <div class="form-group">
                    <label for="instType">Institution Type *</label>
                    <select id="instType" name="instType" required>
                        <option value="" disabled selected>Select Institution Type...</option>
                        <option value="DYES">DYES</option>
                        <option value="Government">Government </option>
                        <option value="Private Academy">Private Academy</option>
                        <option value="School/University">School/University</option>
                        <option value="Independent/Freelance">Independent/Freelance</option>
                    </select>
                </div>
                <div class="form-group hidden" id="dyesLocationGroup">
                    <label for="dyesLocation">DYES Location *</label>
                    <select id="dyesLocation" name="dyesLocation">
                        <option value="" disabled selected>Select Location...</option>
                        <option value="Bengaluru">Bengaluru</option>
                        <option value="Mysuru">Mysuru</option>
                        <option value="Belagavi">Belagavi</option>
                        <option value="Dharwad">Dharwad</option>
                        <option value="Kalaburagi">Kalaburagi</option>
                        <option value="Mangaluru">Mangaluru</option>
                        <option value="Other">Other</option>
                    </select>
                    <input type="text" id="otherDyesLocationText" name="otherDyesLocationText" placeholder="Please specify location" class="hidden" style="margin-top: 10px;">
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>5. System Relationship Data</legend>

            <div class="checkbox-group">
                <label>
                    <input type="checkbox" name="consent" required>
                    <strong>Consent Declaration:</strong> I confirm I have permission from the athlete/parent to receive sensitive medical and performance reports.
                </label>
            </div>
        </fieldset>

        <button type="submit" class="submit-btn">Submit Registration</button>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        var dobInput = document.getElementById('dob');
        var ageInput = document.getElementById('age');

        dobInput.addEventListener('change', function() {
            if (this.value) {
                var dobDate = new Date(this.value);
                var today = new Date();
                var age = today.getFullYear() - dobDate.getFullYear();
                var monthDiff = today.getMonth() - dobDate.getMonth();
                if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dobDate.getDate())) {
                    age--;
                }
                ageInput.value = age;
            } else {
                ageInput.value = '';
            }
        });

        var pinInput = document.getElementById('pin');
        var cityInput = document.getElementById('city');
        var stateInput = document.getElementById('state');

        pinInput.addEventListener('input', function() {
            var pin = this.value.trim();
            if (pin.length === 6 && /^\d+$/.test(pin)) {
                fetch('https://api.postalpincode.in/pincode/' + pin)
                    .then(function(response) { return response.json(); })
                    .then(function(data) {
                        if (data && data[0] && data[0].Status === 'Success') {
                            var postOffice = data[0].PostOffice[0];
                            cityInput.value = postOffice.District;
                            stateInput.value = postOffice.State;
                        } else {
                            cityInput.value = '';
                            stateInput.value = '';
                        }
                    })
                    .catch(function(error) {
                        console.error('Error fetching PIN data:', error);
                    });
            }
        });

        var instTypeSelect = document.getElementById('instType');
        var dyesLocationGroup = document.getElementById('dyesLocationGroup');
        var dyesLocationSelect = document.getElementById('dyesLocation');
        var otherDyesLocationText = document.getElementById('otherDyesLocationText');

        instTypeSelect.addEventListener('change', function() {
            if (this.value === 'DYES') {
                dyesLocationGroup.classList.remove('hidden');
                dyesLocationSelect.setAttribute('required', 'required');
            } else {
                dyesLocationGroup.classList.add('hidden');
                dyesLocationSelect.removeAttribute('required');
                dyesLocationSelect.value = '';
                otherDyesLocationText.classList.add('hidden');
                otherDyesLocationText.removeAttribute('required');
                otherDyesLocationText.value = '';
            }
        });

        var genderRadios = document.querySelectorAll('input[name="gender"]');
        var otherGenderText = document.getElementById('otherGenderText');

        genderRadios.forEach(function(radio) {
            radio.addEventListener('change', function() {
                if (this.value === 'Other') {
                    otherGenderText.classList.remove('hidden');
                    otherGenderText.setAttribute('required', 'required');
                } else {
                    otherGenderText.classList.add('hidden');
                    otherGenderText.removeAttribute('required');
                    otherGenderText.value = '';
                }
            });
        });

        var roleSelect = document.getElementById('role');
        var otherRoleText = document.getElementById('otherRoleText');

        roleSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherRoleText.classList.remove('hidden');
                otherRoleText.setAttribute('required', 'required');
            } else {
                otherRoleText.classList.add('hidden');
                otherRoleText.removeAttribute('required');
                otherRoleText.value = '';
            }
        });

        dyesLocationSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherDyesLocationText.classList.remove('hidden');
                otherDyesLocationText.setAttribute('required', 'required');
            } else {
                otherDyesLocationText.classList.add('hidden');
                otherDyesLocationText.removeAttribute('required');
                otherDyesLocationText.value = '';
            }
        });

        var clubSelect = document.getElementById('club');
        var otherClubText = document.getElementById('otherClubText');

        clubSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherClubText.classList.remove('hidden');
                otherClubText.setAttribute('required', 'required');
            } else {
                otherClubText.classList.add('hidden');
                otherClubText.removeAttribute('required');
                otherClubText.value = '';
            }
        });
    });
</script>

</body>
</html>
