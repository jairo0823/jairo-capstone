<?php
require 'config.php';

// Enable full error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect form data
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $tradename = $_POST['tradename'] ?? '';
    $store_premises = $_POST['store_premises'] ?? '';
    $store_location = $_POST['store_location'] ?? '';
    $ownership = $_POST['ownership'] ?? '';
    $company_name = $_POST['company_name'] ?? '';
    $business_address = $_POST['business_address'] ?? '';
    $tin = $_POST['tin'] ?? '';
    $office_tel = $_POST['office_tel'] ?? '';
    $tenant_representative = $_POST['tenant_representative'] ?? '';
    $contact_person = $_POST['contact_person'] ?? '';
    $position = $_POST['position'] ?? '';
    $contact_tel = $_POST['contact_tel'] ?? '';
    $mobile = $_POST['mobile'] ?? '';
    $prepared_by = $_POST['prepared_by'] ?? '';
    $business_type = $_POST['business_type'] ?? '';
    $email_tenant = $_POST['email_tenant'] ?? '';
    $stall_id = $_POST['stall_id'] ?? '';

    // Validate required fields
    $required_fields = [$email, $password, $tradename, $store_premises, $store_location, 
                       $ownership, $company_name, $business_address, $prepared_by, $business_type, $stall_id];
    
    foreach ($required_fields as $field) {
        if (empty($field)) {
            die('Please fill all required fields.');
        }
    }

    // Check if email exists
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
    $stmt->execute(['email' => $email]);
    if ($stmt->fetch()) {
        die('Email already exists.');
    }

    // Create user
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO users (username, email, password, role) VALUES (:username, :email, :password, :role)');
    $stmt->execute([
        'username' => $email,
        'email' => $email,
        'password' => $passwordHash,
        'role' => 'tenant'
    ]);
    $user_id = $pdo->lastInsertId();

    // Handle file uploads
    $upload_dir = 'uploads/' . $user_id . '/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Process all uploaded files
    $uploaded_files = [];
    foreach ($_FILES as $field_name => $file_data) {
        if (is_array($file_data['name'])) {
            // Handle multiple files in one field
            foreach ($file_data['name'] as $index => $name) {
                if ($file_data['error'][$index] === UPLOAD_ERR_OK) {
                    $tmp_name = $file_data['tmp_name'][$index];
                    $file_name = uniqid() . '_' . basename($name);
                    $target_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($tmp_name, $target_path)) {
                        $uploaded_files[$field_name][] = $target_path;
                    }
                }
            }
        } else {
            // Handle single file upload
            if ($file_data['error'] === UPLOAD_ERR_OK) {
                $file_name = uniqid() . '_' . basename($file_data['name']);
                $target_path = $upload_dir . $file_name;
                
                if (move_uploaded_file($file_data['tmp_name'], $target_path)) {
                    $uploaded_files[$field_name] = $target_path;
                }
            }
        }
    }

    // Insert tenant details
    $stmt = $pdo->prepare('INSERT INTO tenant_details 
        (user_id, tradename, store_premises, store_location, ownership, company_name, 
         business_address, tin, office_tel, tenant_representative, contact_person, 
         position, contact_tel, mobile, email, prepared_by, business_type, documents, stall_id) 
        VALUES 
        (:user_id, :tradename, :store_premises, :store_location, :ownership, :company_name, 
         :business_address, :tin, :office_tel, :tenant_representative, :contact_person, 
         :position, :contact_tel, :mobile, :email, :prepared_by, :business_type, :documents, :stall_id)');
    
    $stmt->execute([
        'user_id' => $user_id,
        'tradename' => $tradename,
        'store_premises' => $store_premises,
        'store_location' => $store_location,
        'ownership' => $ownership,
        'company_name' => $company_name,
        'business_address' => $business_address,
        'tin' => $tin,
        'office_tel' => $office_tel,
        'tenant_representative' => $tenant_representative,
        'contact_person' => $contact_person,
        'position' => $position,
        'contact_tel' => $contact_tel,
        'mobile' => $mobile,
        'email' => $email_tenant,
        'prepared_by' => $prepared_by,
        'business_type' => $business_type,
        'documents' => $upload_dir, // Storing just the directory path
        'stall_id' => $stall_id
    ]);

    echo '<script>alert("Registration successful with ' . count($uploaded_files) . ' files uploaded."); window.location.href = "login.php";</script>';
    exit;
}
?>

<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1" name="viewport"/>
    <title>Tenant Registration - Xentro Mall</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&amp;display=swap" rel="stylesheet"/>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
        }
        /* Custom scrollbar for requirements container */
        #requirements-container {
            max-height: 180px;
            overflow-y: auto;
        }
        /* Hide default radio button */
        input[type="radio"] {
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid #10b981;
            border-radius: 9999px;
            position: relative;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-right: 0.5rem;
            vertical-align: middle;
        }
        input[type="radio"]:checked {
            border-color: #22c55e; /* green */
            background-color: #22c55e;
        }
        input[type="radio"]:checked::after {
            content: "";
            position: absolute;
            top: 0.25rem;
            left: 0.25rem;
            width: 0.5rem;
            height: 0.5rem;
            background: white;
            border-radius: 9999px;
        }
        .document-upload {
            margin-bottom: 1rem;
        }
        .document-upload label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #1e40af;
        }
    </style>
</head>
<body class="min-h-screen p-2 py-4">
<div class="w-full max-w-4xl bg-white rounded-xl shadow-lg p-4 md:p-6 mx-auto">
    <!-- Header with Logo -->
    <div class="flex flex-col items-center mb-4">
        <img src="img/logo.jpg" alt="XentroMall Logo" class="w-16 h-16 object-contain mb-2" />
        <h1 class="text-xl font-bold text-slate-900 text-center mb-1">
            XentroMall Tenant Registration
        </h1>
        <p class="text-xs text-slate-600 text-center">Complete your tenant information and document submission</p>
    </div>
    <form action="" class="space-y-4" enctype="multipart/form-data" method="POST">
        <input type="hidden" value="<?php echo $_GET['stall_id'];?>" name="stall_id">
        
        <!-- Tenant Information Fields (same as before) -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="tradename">
                    Trade Name <span class="text-red-500">*</span>
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="tradename" name="tradename" required="" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="store_premises">
                    Use of Store Premises <span class="text-red-500">*</span>
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="store_premises" name="store_premises" required="" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="store_location">
                    Location/s <span class="text-red-500">*</span>
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="store_location" name="store_location" required="" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="ownership">
                    Ownership <span class="text-red-500">*</span>
                </label>
                <select class="w-full rounded-md border border-blue-300 px-4 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-green-400" id="ownership" name="ownership" required="">
                    <option value="">Select ownership</option>
                    <option value="Corporation">Corporation</option>
                    <option value="Sole Proprietor">Sole Proprietor</option>
                    <option value="Partnership">Partnership</option>
                </select>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="company_name">
                    Company Name <span class="text-red-500">*</span>
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="company_name" name="company_name" required="" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="business_address">
                    Business Address <span class="text-red-500">*</span>
                </label>
                <textarea class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400 resize-none" id="business_address" name="business_address" required="" rows="3"></textarea>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="tin">
                    Tax Identification Number (TIN)
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="tin" name="tin" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="office_tel">
                    Office Telephone Number
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="office_tel" name="office_tel" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="tenant_representative">
                    Tenant Representative
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="tenant_representative" name="tenant_representative" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="contact_person">
                    Contact Person
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="contact_person" name="contact_person" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="position">
                    Position
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="position" name="position" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="contact_tel">
                    Telephone Number
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="contact_tel" name="contact_tel" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="mobile">
                    Mobile Number
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="mobile" name="mobile" type="text"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="email_tenant">
                    Email Address
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="email_tenant" name="email_tenant" type="email"/>
            </div>
        </div>
        
        <div>
            <h2 class="text-xl font-semibold text-green-600 mb-2">Consent</h2>
            <p class="text-gray-700 bg-green-50 p-4 rounded-md border border-green-200">
                I hereby give full consent to the Lessor to collect, record, organize, store, update, use, consolidate, block, erase or process information, whether personal, sensitive or privileged, pertaining to myself and the subject hereof.
            </p>
        </div>
        
        <div>
            <label class="block text-green-700 font-semibold mb-1" for="prepared_by">
                Prepared by:
            </label>
            <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="prepared_by" name="prepared_by" type="text"/>
        </div>
        
        <!-- Document Submission Fields -->
        <div>
            <label class="block text-green-700 font-semibold mb-2">
                Business Type <span class="text-red-500">*</span>
            </label>
            <div class="flex flex-col md:flex-row md:space-x-8 space-y-3 md:space-y-0">
                <label class="inline-flex items-center cursor-pointer text-blue-700 font-medium">
                    <input name="business_type" onclick="toggleRequirements()" required="" type="radio" value="corporation"/>
                    <span>Corporation</span>
                </label>
                <label class="inline-flex items-center cursor-pointer text-blue-700 font-medium">
                    <input name="business_type" onclick="toggleRequirements()" type="radio" value="sole"/>
                    <span>Sole Proprietorship</span>
                </label>
                <label class="inline-flex items-center cursor-pointer text-blue-700 font-medium">
                    <input name="business_type" onclick="toggleRequirements()" type="radio" value="franchisee"/>
                    <span>Franchisee</span>
                </label>
            </div>
        </div>
        
        <div class="border border-blue-300 rounded-md p-4 bg-blue-50 text-blue-900 space-y-3" id="requirements-container">
            <div class="hidden" id="corporation-requirements">
                <h3 class="font-semibold text-green-700 mb-2">Corporation Requirements:</h3>
                <ul class="list-disc list-inside space-y-1">
                    <li>Letter of Intent/Concept Papers</li>
                    <li>Company Profile</li>
                    <li>SEC Registration</li>
                    <li>Secretary's Certificate of Authorized Signatory</li>
                    <li>BIR Form 2303</li>
                    <li>2 Valid IDs with 3 Specimen Signatures of Authorized Signatory</li>
                </ul>
            </div>
            <div class="hidden" id="sole-requirements">
                <h3 class="font-semibold text-green-700 mb-2">Sole Proprietorship Requirements:</h3>
                <ul class="list-disc list-inside space-y-1">
                    <li>Letter of Intent/Concept Papers</li>
                    <li>DTI permit</li>
                    <li>BIR Form 2303</li>
                    <li>2 Valid IDs with 3 Specimen Signatures of Authorized Signatory</li>
                </ul>
            </div>
            <div class="hidden" id="franchisee-requirements">
                <h3 class="font-semibold text-green-700 mb-2">Franchisee Requirements:</h3>
                <ul class="list-disc list-inside space-y-1">
                    <li>Letter of Intent/Concept Papers</li>
                    <li>Enrollment letter from Franchisor</li>
                    <li>Photocopy of Franchise Agreement</li>
                    <li>BIR Form 2303</li>
                    <li>2 Valid IDs with 3 Specimen Signatures of Authorized Signatory</li>
                </ul>
            </div>
        </div>
        
<!-- Replace the document upload section with this: -->
<div id="document-upload-section">
    <div id="corporation-files" class="hidden">
        <h3 class="font-semibold text-green-700 mb-2">Upload Corporation Documents:</h3>
        <div class="space-y-4">
            <div>
                <label class="block text-green-700 font-semibold mb-1">Letter of Intent/Concept Papers <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="letter_intent" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Company Profile <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="company_profile" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">SEC Registration <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="sec_registration" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Secretary's Certificate <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="secretary_certificate" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">BIR Form 2303 <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="bir_2303" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Valid ID #1 with Specimen Signatures <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="valid_id_1" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Valid ID #2 with Specimen Signatures <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="valid_id_2" type="file"/>
            </div>
        </div>
    </div>

    <div id="sole-files" class="hidden">
        <h3 class="font-semibold text-green-700 mb-2">Upload Sole Proprietorship Documents:</h3>
        <div class="space-y-4">
            <div>
                <label class="block text-green-700 font-semibold mb-1">Letter of Intent/Concept Papers <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="letter_intent_2" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">DTI Permit <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="dti_permit_2" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">BIR Form 2303 <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="bir_2303_2" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Valid ID #1 with Specimen Signatures <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="valid_id_1_sole" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Valid ID #2 with Specimen Signatures <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="valid_id_2_sole" type="file"/>
            </div>
        </div>
    </div>

    <div id="franchisee-files" class="hidden">
        <h3 class="font-semibold text-green-700 mb-2">Upload Franchisee Documents:</h3>
        <div class="space-y-4">
            <div>
                <label class="block text-green-700 font-semibold mb-1">Letter of Intent/Concept Papers <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="letter_intent_3" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Enrollment Letter from Franchisor <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="enrollment_letter_3" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Photocopy of Franchise Agreement <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="franchise_agreement_3" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">BIR Form 2303 <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="bir_2303_3" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Valid ID #1 with Specimen Signatures <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="valid_id_1_franchisee" type="file"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1">Valid ID #2 with Specimen Signatures <span class="text-red-500">*</span></label>
                <input class="w-full rounded-md border border-blue-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" name="valid_id_2_franchisee" type="file"/>
            </div>
        </div>
    </div>
</div>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="email">
                    Email <span class="text-red-500">*</span>
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="email" name="email" required="" type="email"/>
            </div>
            <div>
                <label class="block text-green-700 font-semibold mb-1" for="password">
                    Password <span class="text-red-500">*</span>
                </label>
                <input class="w-full rounded-md border border-blue-300 px-4 py-2 focus:outline-none focus:ring-2 focus:ring-green-400" id="password" name="password" required="" type="password"/>
            </div>
        </div>
        
        <div class="flex flex-col md:flex-row justify-between items-center space-y-4 md:space-y-0">
            <button class="w-full md:w-auto bg-green-500 hover:bg-green-600 text-white font-semibold rounded-md px-8 py-3 shadow-md transition duration-300 flex items-center justify-center space-x-2" type="submit">
                <i class="fas fa-paper-plane"></i>
                <span>Submit</span>
            </button>
            <a class="w-full md:w-auto border-2 border-blue-500 text-blue-600 hover:bg-blue-100 font-semibold rounded-md px-8 py-3 shadow-md transition duration-300 flex items-center justify-center space-x-2" href="user_stall_page.php">
                <span>Back</span>
                <i class="fas fa-arrow-right"></i>
            </a>
        </div>
    </form>
</div>

<script>
    function toggleRequirements() {
        const type = document.querySelector('input[name="business_type"]:checked')?.value;
        const corp = document.getElementById('corporation-requirements');
        const sole = document.getElementById('sole-requirements');
        const fran = document.getElementById('franchisee-requirements');
        const corpFiles = document.getElementById('corporation-files');
        const soleFiles = document.getElementById('sole-files');
        const franFiles = document.getElementById('franchisee-files');

        // Hide all requirements and file upload sections first
        corp.classList.add('hidden');
        sole.classList.add('hidden');
        fran.classList.add('hidden');
        corpFiles.classList.add('hidden');
        soleFiles.classList.add('hidden');
        franFiles.classList.add('hidden');

        // Remove required attribute from all file inputs
        document.querySelectorAll('#document-upload-section input[type="file"]').forEach(input => {
            input.removeAttribute('required');
        });

        // Show the selected one and set required attributes
        if (type === 'corporation') {
            corp.classList.remove('hidden');
            corpFiles.classList.remove('hidden');
            // Set required for corporation files
            corpFiles.querySelectorAll('input[type="file"]').forEach(input => {
                input.setAttribute('required', 'required');
            });
        } else if (type === 'sole') {
            sole.classList.remove('hidden');
            soleFiles.classList.remove('hidden');
            // Set required for sole proprietorship files
            soleFiles.querySelectorAll('input[type="file"]').forEach(input => {
                input.setAttribute('required', 'required');
            });
        } else if (type === 'franchisee') {
            fran.classList.remove('hidden');
            franFiles.classList.remove('hidden');
            // Set required for franchisee files
            franFiles.querySelectorAll('input[type="file"]').forEach(input => {
                input.setAttribute('required', 'required');
            });
        }
    }

    // Also need to handle form submission to ensure validation
    document.querySelector('form').addEventListener('submit', function(e) {
        // Re-validate the visible file inputs
        const type = document.querySelector('input[name="business_type"]:checked')?.value;
        let fileInputs = [];
        
        if (type === 'corporation') {
            fileInputs = document.querySelectorAll('#corporation-files input[type="file"]');
        } else if (type === 'sole') {
            fileInputs = document.querySelectorAll('#sole-files input[type="file"]');
        } else if (type === 'franchisee') {
            fileInputs = document.querySelectorAll('#franchisee-files input[type="file"]');
        }
        
        let isValid = true;
        fileInputs.forEach(input => {
            if (!input.value) {
                isValid = false;
                input.classList.add('border-red-500');
            } else {
                input.classList.remove('border-red-500');
            }
        });
        
        if (!isValid) {
            e.preventDefault();
            alert('Please upload all required documents for your selected business type.');
        }
    });
</script>

</body>
</html>