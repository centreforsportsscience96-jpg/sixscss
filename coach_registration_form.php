<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Coach & Professional Profile Registration</title>
<style>
    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background-color: #f4f7f6;
        padding: 20px;
        color: #333;
    }
    .form-container {
        max-width: 800px;
        margin: 0 auto;
        background: #ffffff;
        padding: 30px;
        border-radius: 8px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.1);
    }
    h2 {
        color: #2c3e50;
        text-align: center;
        border-bottom: 2px solid #3498db;
        padding-bottom: 10px;
        margin-bottom: 25px;
    }
    fieldset {
        border: 1px solid #e0e0e0;
        border-radius: 6px;
        padding: 20px;
        margin-bottom: 25px;
        background-color: #fafafa;
    }
    legend {
        font-weight: bold;
        color: #3498db;
        background: #fff;
        padding: 0 10px;
        border: 1px solid #e0e0e0;
        border-radius: 4px;
    }
    .form-row {
        display: flex;
        gap: 15px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }
    .form-group {
        flex: 1;
        min-width: 200px;
    }
    .form-group.full-width {
        flex: 100%;
    }
    label {
        display: block;
        margin-bottom: 6px;
        font-weight: bold;
        color: #555;
        font-size: 0.9em;
    }
    input[type="text"],
    input[type="email"],
    input[type="tel"],
    input[type="number"],
    input[type="date"],
    select,
    textarea {
        width: 100%;
        padding: 10px;
        border: 1px solid #ccc;
        border-radius: 4px;
        box-sizing: border-box;
        font-family: inherit;
    }
    textarea {
        resize: vertical;
    }
    .radio-group, .checkbox-group {
        display: flex;
        gap: 15px;
        padding: 10px 0;
        flex-wrap: wrap;
    }
    .radio-group label, .checkbox-group label {
        font-weight: normal;
        display: flex;
        align-items: center;
        margin-bottom: 0;
        cursor: pointer;
    }
    .radio-group input, .checkbox-group input {
        margin-right: 8px;
    }
    .help-text {
        font-size: 0.8em;
        color: #7f8c8d;
        margin-top: 4px;
        display: block;
    }
    .submit-btn {
        background-color: #3498db;
        color: white;
        padding: 12px 25px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 16px;
        font-weight: bold;
        width: 100%;
        transition: background-color 0.3s;
    }
    .submit-btn:hover {
        background-color: #2980b9;
    }
</style>
</head>
<body>
<div class="form-container">
    <h2>Coach & Professional Profile Registration</h2>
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
                <input type="text" id="otherGenderText" name="otherGenderText" placeholder="Please specify gender" style="display: none; margin-top: 10px;">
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
                    <input type="text" id="otherRoleText" name="otherRoleText" placeholder="Please specify role" style="display: none; margin-top: 10px;">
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
                    <input type="text" id="otherClubText" name="otherClubText" placeholder="Please specify club/team/academy" style="display: none; margin-top: 10px;">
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
                <div class="form-group" id="dyesLocationGroup" style="display: none;">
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
                    <input type="text" id="otherDyesLocationText" name="otherDyesLocationText" placeholder="Please specify location" style="display: none; margin-top: 10px;">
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
                dyesLocationGroup.style.display = 'block';
                dyesLocationSelect.setAttribute('required', 'required');
            } else {
                dyesLocationGroup.style.display = 'none';
                dyesLocationSelect.removeAttribute('required');
                dyesLocationSelect.value = '';
                otherDyesLocationText.style.display = 'none';
                otherDyesLocationText.removeAttribute('required');
                otherDyesLocationText.value = '';
            }
        });

        var genderRadios = document.querySelectorAll('input[name="gender"]');
        var otherGenderText = document.getElementById('otherGenderText');

        genderRadios.forEach(function(radio) {
            radio.addEventListener('change', function() {
                if (this.value === 'Other') {
                    otherGenderText.style.display = 'block';
                    otherGenderText.setAttribute('required', 'required');
                } else {
                    otherGenderText.style.display = 'none';
                    otherGenderText.removeAttribute('required');
                    otherGenderText.value = '';
                }
            });
        });

        var roleSelect = document.getElementById('role');
        var otherRoleText = document.getElementById('otherRoleText');

        roleSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherRoleText.style.display = 'block';
                otherRoleText.setAttribute('required', 'required');
            } else {
                otherRoleText.style.display = 'none';
                otherRoleText.removeAttribute('required');
                otherRoleText.value = '';
            }
        });

        dyesLocationSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherDyesLocationText.style.display = 'block';
                otherDyesLocationText.setAttribute('required', 'required');
            } else {
                otherDyesLocationText.style.display = 'none';
                otherDyesLocationText.removeAttribute('required');
                otherDyesLocationText.value = '';
            }
        });

        var clubSelect = document.getElementById('club');
        var otherClubText = document.getElementById('otherClubText');

        clubSelect.addEventListener('change', function() {
            if (this.value === 'Other') {
                otherClubText.style.display = 'block';
                otherClubText.setAttribute('required', 'required');
            } else {
                otherClubText.style.display = 'none';
                otherClubText.removeAttribute('required');
                otherClubText.value = '';
            }
        });
    });
</script>

</body>
</html>
