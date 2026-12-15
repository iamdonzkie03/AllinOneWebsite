<?php
/* Seller/provider application workflow for the public ZC Marketplace. */
$sellerApplication = null;
$sellerApplicationNotice = '';
$sellerApplicationError = '';
$sellerApplicationOptions = [
    'business_types' => ['Sole Proprietorship','Corporation/Cooperative/Partnership','Single Person Corporation'],
    'authorities' => ['Department of Trade and Industry (DTI)','Security and Exchange Commission (SEC)','Cooperative Development Authority (CDA)'],
    'permits' => ['Business Permit/Mayor\'s Permit','DHSUD License to Sell (LTS)','FDA License to Operate (LTO)','Sanitary Permit & Health Certificates','Fire Safety Inspection Certificate (FSIC)','Locational / Zoning Clearance','Barangay Clearance','BIR Certificate of Registration (COR / Form 2303)','Special / Ambulant / Bazaar Vendor Permits','Import Commodity Clearance (ICC)','Other Permits/Licenses'],
    'government_ids' => ['Philippine National ID','Philippine Passport','Driver’s License','PRC ID','Postal ID','Voter’s ID','SSS ID / UMID / MySSS Card','GSIS ID','PhilHealth ID','TIN ID','Pag-IBIG Loyalty Card Plus','Others']
];
if ($moduleSlug === 'marketplace') {
    $pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_seller_accounts (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      user_id BIGINT UNSIGNED NOT NULL,
      registered_last_name VARCHAR(120) NOT NULL,
      registered_first_name VARCHAR(120) NOT NULL,
      registered_middle_name VARCHAR(120) NULL,
      registered_suffix VARCHAR(40) NULL,
      business_type VARCHAR(100) NOT NULL,
      business_name VARCHAR(220) NOT NULL,
      business_address TEXT NOT NULL,
      zip_code VARCHAR(12) NOT NULL,
      registration_authority VARCHAR(180) NOT NULL,
      registration_files LONGTEXT NULL,
      permits_json LONGTEXT NULL,
      permit_other TEXT NULL,
      permit_files LONGTEXT NULL,
      government_ids_json LONGTEXT NULL,
      government_id_other VARCHAR(180) NULL,
      id_files LONGTEXT NULL,
      business_email VARCHAR(190) NOT NULL,
      business_contact VARCHAR(40) NOT NULL,
      vat_status VARCHAR(40) NOT NULL,
      sworn_declaration VARCHAR(5) NOT NULL DEFAULT 'No',
      sworn_file_path VARCHAR(500) NULL,
      terms_accepted TINYINT(1) NOT NULL DEFAULT 0,
      application_status VARCHAR(30) NOT NULL DEFAULT 'Draft',
      submitted_at DATETIME NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_marketplace_seller_user (user_id),
      INDEX idx_marketplace_seller_status (application_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $productTableCheck = $pdo->query("SHOW TABLES LIKE 'marketplace_products'");
    if ($productTableCheck->fetchColumn()) {
        $productSellerColumnCheck = $pdo->query("SHOW COLUMNS FROM marketplace_products LIKE 'seller_account_id'");
        if (!$productSellerColumnCheck->fetch(PDO::FETCH_ASSOC)) {
            $pdo->exec("ALTER TABLE marketplace_products ADD COLUMN seller_account_id BIGINT UNSIGNED NULL AFTER subcategory_id");
            $pdo->exec("ALTER TABLE marketplace_products ADD INDEX idx_marketplace_product_seller(seller_account_id)");
        }
    }
    if ($isPublicUserSignedIn) {
        $sellerUserId = (int)$currentPublicUser['id'];
        $sellerLoad = $pdo->prepare('SELECT * FROM marketplace_seller_accounts WHERE user_id=? LIMIT 1');
        $sellerLoad->execute([$sellerUserId]);
        $sellerApplication = $sellerLoad->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['form_action'] ?? '') === 'save_seller_application') {
            try {
                if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
                    throw new RuntimeException('Your session security token has expired. Refresh the page and try again.');
                }
                if ($sellerApplication && in_array((string)$sellerApplication['application_status'], ['Pending Approval','Approved'], true)) {
                    throw new RuntimeException('Your seller application has already been submitted and is awaiting administrator review.');
                }
                $value = static fn(string $key): string => trim((string)($_POST[$key] ?? ''));
                $lastName=$value('registered_last_name');$firstName=$value('registered_first_name');
                $middleName=$value('registered_middle_name');$suffix=$value('registered_suffix');
                $businessType=$value('business_type');$businessName=$value('business_name');
                $businessAddress=$value('business_address');$zipCode=$value('zip_code');
                $authority=$value('registration_authority');$businessEmail=strtolower($value('business_email'));
                $businessContact=$value('business_contact');$vatStatus=$value('vat_status');
                $sworn=$value('sworn_declaration') ?: 'No';$permitOther=$value('permit_other');
                $governmentIdOther=$value('government_id_other');$action=$value('seller_action');
                $permits=array_values(array_intersect($sellerApplicationOptions['permits'],array_map('strval',(array)($_POST['permits']??[]))));
                $governmentIds=array_values(array_intersect($sellerApplicationOptions['government_ids'],array_map('strval',(array)($_POST['government_ids']??[]))));
                if ($lastName===''||$firstName===''||!in_array($businessType,$sellerApplicationOptions['business_types'],true)||$businessName===''||$businessAddress===''||$zipCode===''||!in_array($authority,$sellerApplicationOptions['authorities'],true)||!filter_var($businessEmail,FILTER_VALIDATE_EMAIL)||$businessContact===''||!in_array($vatStatus,['VAT Registered','Non-VAT Registered'],true)||!in_array($sworn,['Yes','No'],true)||!$permits||!$governmentIds) {
                    throw new RuntimeException('Complete all required Seller Information fields and choose at least one permit/license and government-issued ID.');
                }
                if (in_array('Other Permits/Licenses',$permits,true) && $permitOther==='') throw new RuntimeException('Please specify the other permit/license.');
                if (in_array('Others',$governmentIds,true) && $governmentIdOther==='') throw new RuntimeException('Please specify the other government-issued ID.');
                if (!isset($_POST['terms_accepted'])) throw new RuntimeException('Please agree to the Terms and Conditions and Data Privacy Policy.');
                if (!in_array($action,['save','submit'],true)) throw new RuntimeException('Choose Save or Submit to continue.');

                $creatorName=trim((string)($currentPublicUser['full_name']??$currentPublicUser['nickname']??'Creator'));
                $creatorName=preg_replace('/[^A-Za-z0-9_-]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$creatorName)?:$creatorName);
                $creatorName=trim((string)$creatorName,'-_');
                if($creatorName==='')$creatorName='Creator';
                $sellerFolder=$sellerUserId.'-'.$creatorName;
                $relativeRoot='seller/'.$sellerFolder;
                $uploadRoot=__DIR__.'/../public/'.$relativeRoot;
                if (!is_dir($uploadRoot) && !mkdir($uploadRoot,0775,true) && !is_dir($uploadRoot)) throw new RuntimeException('The seller document upload folder could not be created.');
                $allowedExtensions=['pdf','doc','docx','jpg','jpeg','tif','tiff','bmp','png','avif','webp'];
                $saveMultiple=static function(string $field,array $existing,string $category) use($uploadRoot,$relativeRoot,$allowedExtensions): array {
                    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]['name']??null)) return $existing;
                    $targetDirectory=$uploadRoot.($category!==''?'/'.$category:'');
                    $targetRelative=$relativeRoot.($category!==''?'/'.$category:'');
                    if(!is_dir($targetDirectory)&&!mkdir($targetDirectory,0775,true)&&!is_dir($targetDirectory))throw new RuntimeException('A seller document category folder could not be created.');
                    $files=$_FILES[$field];$saved=$existing;
                    foreach($files['name'] as $i=>$originalName){
                        $error=(int)($files['error'][$i]??UPLOAD_ERR_NO_FILE);
                        if($error===UPLOAD_ERR_NO_FILE)continue;
                        if($error!==UPLOAD_ERR_OK)throw new RuntimeException('One of the selected documents could not be uploaded.');
                        $size=(int)($files['size'][$i]??0);
                        if($size<1||$size>10*1024*1024)throw new RuntimeException('Each uploaded document must be 10MB or smaller.');
                        $extension=strtolower(pathinfo((string)$originalName,PATHINFO_EXTENSION));
                        if(!in_array($extension,$allowedExtensions,true))throw new RuntimeException('Unsupported document type. Upload PDF, Word, JPEG, JPG, TIFF, BMP, PNG, AVIF or WEBP files only.');
                        $tmp=(string)($files['tmp_name'][$i]??'');
                        if(!is_uploaded_file($tmp))throw new RuntimeException('An uploaded document could not be verified.');
                        $baseName=pathinfo(basename((string)$originalName),PATHINFO_FILENAME);
                        $safeBase=preg_replace('/[^A-Za-z0-9_-]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$baseName)?:$baseName);
                        $safeBase=trim((string)$safeBase,'-_')?:'document';
                        $filename=$safeBase.'.'.$extension;$suffix=1;
                        while(file_exists($targetDirectory.'/'.$filename)){$filename=$safeBase.'-'.$suffix.'.'.$extension;$suffix++;}
                        if(!move_uploaded_file($tmp,$targetDirectory.'/'.$filename))throw new RuntimeException('A document could not be saved. Please try again.');
                        $saved[]=['path'=>$targetRelative.'/'.$filename,'name'=>basename((string)$originalName)];
                    }
                    return $saved;
                };
                $existingJson=static function($raw): array {$decoded=json_decode((string)$raw,true);return is_array($decoded)?$decoded:[];};
                $registrationFiles=$saveMultiple('registration_files',$existingJson($sellerApplication['registration_files']??'[]'),'Business Registration Certificate');
                $permitFiles=$saveMultiple('permit_files',$existingJson($sellerApplication['permit_files']??'[]'),'Permits and Licenses');
                $idFiles=$saveMultiple('id_files',$existingJson($sellerApplication['id_files']??'[]'),'Government Issued  ID');
                if (!$registrationFiles) throw new RuntimeException('Upload at least one Business Registration Certificate.');
                $swornFile=(string)($sellerApplication['sworn_file_path']??'');
                if ($sworn==='Yes' && isset($_FILES['sworn_file']) && (int)($_FILES['sworn_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
                    $one=$_FILES['sworn_file'];$ext=strtolower(pathinfo((string)$one['name'],PATHINFO_EXTENSION));
                    if ((int)$one['error']!==UPLOAD_ERR_OK||(int)$one['size']<1||(int)$one['size']>10*1024*1024||!in_array($ext,$allowedExtensions,true)||!is_uploaded_file((string)$one['tmp_name'])) throw new RuntimeException('The Sworn Declaration document must be a supported file type and 10MB or smaller.');
                    $swornDirectory=$uploadRoot.'/Sworn Declaration';$swornRelative=$relativeRoot.'/Sworn Declaration';
                    if(!is_dir($swornDirectory)&&!mkdir($swornDirectory,0775,true)&&!is_dir($swornDirectory))throw new RuntimeException('The Sworn Declaration folder could not be created.');
                    $swornBase=pathinfo(basename((string)$one['name']),PATHINFO_FILENAME);$swornBase=preg_replace('/[^A-Za-z0-9_-]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$swornBase)?:$swornBase);$swornBase=trim((string)$swornBase,'-_')?:'sworn-declaration';
                    $filename=$swornBase.'.'.$ext;$suffix=1;while(file_exists($swornDirectory.'/'.$filename)){$filename=$swornBase.'-'.$suffix.'.'.$ext;$suffix++;}
                    if(!move_uploaded_file((string)$one['tmp_name'],$swornDirectory.'/'.$filename))throw new RuntimeException('The Sworn Declaration document could not be saved.');
                    $swornFile=$swornRelative.'/'.$filename;
                }
                if($sworn==='Yes'&&$swornFile==='')throw new RuntimeException('Upload the Sworn Declaration document when Yes is selected.');
                if($sworn==='No')$swornFile='';
                $status=$action==='submit'?'Pending Approval':'Draft';
                $submittedAt=$action==='submit'?date('Y-m-d H:i:s'):null;
                $params=[$lastName,$firstName,$middleName?:null,$suffix?:null,$businessType,$businessName,$businessAddress,$zipCode,$authority,json_encode($registrationFiles,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),json_encode($permits,JSON_UNESCAPED_UNICODE),$permitOther?:null,json_encode($permitFiles,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),json_encode($governmentIds,JSON_UNESCAPED_UNICODE),$governmentIdOther?:null,json_encode($idFiles,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),$businessEmail,$businessContact,$vatStatus,$sworn,$swornFile?:null,1,$status,$submittedAt];
                if($sellerApplication){
                    $sql='UPDATE marketplace_seller_accounts SET registered_last_name=?,registered_first_name=?,registered_middle_name=?,registered_suffix=?,business_type=?,business_name=?,business_address=?,zip_code=?,registration_authority=?,registration_files=?,permits_json=?,permit_other=?,permit_files=?,government_ids_json=?,government_id_other=?,id_files=?,business_email=?,business_contact=?,vat_status=?,sworn_declaration=?,sworn_file_path=?,terms_accepted=?,application_status=?,submitted_at=? WHERE user_id=?';
                    $params[]=$sellerUserId;$stmt=$pdo->prepare($sql);$stmt->execute($params);
                }else{
                    $sql='INSERT INTO marketplace_seller_accounts (registered_last_name,registered_first_name,registered_middle_name,registered_suffix,business_type,business_name,business_address,zip_code,registration_authority,registration_files,permits_json,permit_other,permit_files,government_ids_json,government_id_other,id_files,business_email,business_contact,vat_status,sworn_declaration,sworn_file_path,terms_accepted,application_status,submitted_at,user_id) VALUES ('.implode(',',array_fill(0,count($params),'?')).',?)';
                    $params[]=$sellerUserId;$stmt=$pdo->prepare($sql);$stmt->execute($params);
                }
                header('Location: index.php?session_context=creator&module=marketplace&seller_notice='.($action==='submit'?'submitted':'saved'));
                exit;
            } catch(Throwable $sellerSaveError) {
                $sellerApplicationError=$sellerSaveError->getMessage();
                $sellerApplication=array_merge($sellerApplication??[],$_POST);
                $sellerApplication['permits_json']=json_encode((array)($_POST['permits']??[]),JSON_UNESCAPED_UNICODE);
                $sellerApplication['government_ids_json']=json_encode((array)($_POST['government_ids']??[]),JSON_UNESCAPED_UNICODE);
            }
        }
    }
    $sellerNotice=(string)($_GET['seller_notice']??'');
    if(in_array($sellerNotice,['saved','submitted'],true))$sellerApplicationNotice=$sellerNotice;
}
