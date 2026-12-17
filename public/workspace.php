<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$user=require_login();
if ($user['role']==='system_admin') { header('Location: admin.php'); exit; }
if ($user['account_status']!=='approved') { session_destroy(); header('Location: login.php'); exit; }

// Normalize identity components for safe Creator upload folder and filename tokens.
$creatorPathToken=static function(string $value): string {
    $value=trim($value);
    $ascii=function_exists('iconv')?iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$value):$value;
    return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','_', (string)($ascii!==false?$ascii:$value)),'_'));
};

// Ensure Creator profile fields exist before selecting them. This is deliberately
// idempotent so existing Laragon databases are upgraded on their next visit.
$creatorProfileColumns = [
    'last_name' => 'VARCHAR(100) NULL',
    'first_name' => 'VARCHAR(100) NULL',
    'middle_name' => 'VARCHAR(100) NULL',
    'name_suffix' => 'VARCHAR(30) NULL',
    'avatar_path' => 'VARCHAR(500) NULL',
    'banner_path' => 'VARCHAR(500) NULL',
    'short_bio' => 'VARCHAR(500) NULL',
    'facebook_url' => 'VARCHAR(500) NULL',
    'x_url' => 'VARCHAR(500) NULL',
    'youtube_url' => 'VARCHAR(500) NULL',
    'other_social_links' => 'LONGTEXT NULL',
    'affiliate_links' => 'LONGTEXT NULL',
    'direct_support_url' => 'VARCHAR(500) NULL',
    'ecommerce_url' => 'VARCHAR(500) NULL',
];
$profileColumnCheck=$pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'users\' AND COLUMN_NAME=?');
foreach ($creatorProfileColumns as $column=>$definition) {
    $profileColumnCheck->execute([$column]);
    if ((int)$profileColumnCheck->fetchColumn()===0) {
        $pdo->exec("ALTER TABLE users ADD COLUMN {$column} {$definition}");
    }
}
// Save an individual Creator profile section.
$profileSaveMessage='';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='save_creator_profile_section') {
    verify_csrf();
    $section=(string)($_POST['profile_section']??'');
    $creatorId=(int)$user['id'];
    if ($section==='identity') {
        $beforeStmt=$pdo->prepare('SELECT last_name,first_name,middle_name,name_suffix,full_name,nickname,email,mobile_no,birthdate,birthplace,credential_notes,avatar_path,banner_path FROM users WHERE id=? LIMIT 1');
        $beforeStmt->execute([$creatorId]); $beforeProfile=$beforeStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $lastName=trim((string)($_POST['last_name']??''));
        $firstName=trim((string)($_POST['first_name']??''));
        $middleName=trim((string)($_POST['middle_name']??''));
        $suffix=trim((string)($_POST['name_suffix']??''));
        $nickname=trim((string)($_POST['nickname']??''));
        $email=strtolower(trim((string)($_POST['email']??'')));
        $mobile=preg_replace('/[\s()-]/','',trim((string)($_POST['mobile_no']??'')))??'';
        $birthdate=trim((string)($_POST['birthdate']??''));
        $birthplace=trim((string)($_POST['birthplace']??''));
        $shortBio=trim((string)($_POST['credential_notes']??''));
        $newPassword=(string)($_POST['new_password']??'');
        $confirmPassword=(string)($_POST['confirm_password']??'');
        if ($lastName==='' || $firstName==='' || mb_strlen($lastName)>100 || mb_strlen($firstName)>100 || mb_strlen($middleName)>100 || mb_strlen($suffix)>30 || mb_strlen($nickname)>80 || mb_strlen($shortBio)>500) { http_response_code(422); exit('Please provide a valid Lastname and Firstname and check the allowed field lengths.'); }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($email)>190) { http_response_code(422); exit('Please enter a valid email address.'); }
        if ($mobile!=='' && !preg_match('/^\+?[0-9]{7,16}$/',$mobile)) { http_response_code(422); exit('Please enter a valid mobile number.'); }
        $birthdateValue=null;
        if ($birthdate!=='') { $dateCheck=DateTime::createFromFormat('Y-m-d',$birthdate); if (!$dateCheck || $dateCheck->format('Y-m-d')!==$birthdate || $birthdate>date('Y-m-d')) { http_response_code(422); exit('Please enter a valid birthdate.'); } $birthdateValue=$birthdate; }
        $emailCheck=$pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1'); $emailCheck->execute([$email,$creatorId]);
        if ($emailCheck->fetchColumn()) { http_response_code(422); exit('That email address is already in use.'); }
        if ($newPassword!=='' || $confirmPassword!=='') {
            if ($newPassword!==$confirmPassword) { http_response_code(422); exit('The new password and retyped password do not match.'); }
            if (strlen($newPassword)<10 || !preg_match('/[A-Z]/',$newPassword) || !preg_match('/[a-z]/',$newPassword) || !preg_match('/[0-9]/',$newPassword) || !preg_match('/[^A-Za-z0-9]/',$newPassword)) { http_response_code(422); exit('Password must be at least 10 characters and include uppercase, lowercase, number, and symbol characters.'); }
        }
        $avatarPath=null; $bannerPath=null;
        foreach (['avatar'=>'avatar_path','banner'=>'banner_path'] as $input=>$column) {
            if (!isset($_FILES[$input]) || (int)$_FILES[$input]['error']===UPLOAD_ERR_NO_FILE) continue;
            if ((int)$_FILES[$input]['error']!==UPLOAD_ERR_OK || (int)$_FILES[$input]['size']>10*1024*1024) { http_response_code(422); exit('Each profile image must be 10 MB or smaller.'); }
            $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES[$input]['tmp_name']); $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/avif'=>'avif','image/webp'=>'webp'];
            if (!isset($extensions[$mime])) { http_response_code(422); exit('Profile images must be JPEG, JPG, PNG, AVIF, or WebP files.'); }
            $birthdayToken=$birthdateValue!==null?str_replace('-','',$birthdateValue):'no_birthday';
            $folderParts=[$creatorPathToken($lastName),$creatorPathToken($firstName),$creatorPathToken($middleName)?:'no_middle_name',$creatorPathToken($suffix)?:'no_suffix',$birthdayToken];
            $creatorFolderName=implode('_',$folderParts);
            $creatorRoot=__DIR__.'/creator/'.$creatorFolderName;
            if (is_dir($creatorRoot) && is_file($creatorRoot.'/.creator-id') && trim((string)file_get_contents($creatorRoot.'/.creator-id'))!==(string)$creatorId) {
                $creatorFolderName.='_'.$creatorId;
                $creatorRoot=__DIR__.'/creator/'.$creatorFolderName;
            }
            $targetDirectory=$creatorRoot.'/'.$input;
            if (!is_dir($targetDirectory) && !mkdir($targetDirectory,0755,true) && !is_dir($targetDirectory)) { http_response_code(500); exit('Unable to create your Creator photo folder.'); }
            @file_put_contents($creatorRoot.'/.creator-id',(string)$creatorId,LOCK_EX);
            $nicknameToken=$creatorPathToken($nickname)?:'creator';
            $filePrefix=$input==='avatar'?'avatar':'banner';
            $filename=$filePrefix.'_'.$nicknameToken.'_'.$birthdayToken.'.'.$extensions[$mime];
            $counter=2;
            while (is_file($targetDirectory.'/'.$filename)) { $filename=$filePrefix.'_'.$nicknameToken.'_'.$birthdayToken.'_'.$counter.'.'.$extensions[$mime]; $counter++; }
            if (!move_uploaded_file($_FILES[$input]['tmp_name'],$targetDirectory.'/'.$filename)) { http_response_code(500); exit('Unable to save the uploaded profile image.'); }
            $relativePath='creator/'.$creatorFolderName.'/'.$input.'/'.$filename;
            if ($input==='avatar') $avatarPath=$relativePath; else $bannerPath=$relativePath;
        }
        $fullName=$lastName.', '.$firstName.($middleName!==''?' '.$middleName:'').($suffix!==''?' '.$suffix:'');
        $emailChanged=strtolower((string)($beforeProfile['email']??''))!==$email;
        $passwordChanged=$newPassword!=='';
        $detailFields=['last_name'=>$lastName,'first_name'=>$firstName,'middle_name'=>$middleName,'name_suffix'=>$suffix,'full_name'=>$fullName,'nickname'=>$nickname,'mobile_no'=>$mobile,'birthdate'=>$birthdateValue,'birthplace'=>$birthplace,'credential_notes'=>$shortBio];
        $detailsChanged=false;
        foreach($detailFields as $field=>$newValue){$oldValue=(string)($beforeProfile[$field]??'');$newValue=(string)($newValue??'');if($oldValue!==$newValue){$detailsChanged=true;break;}}
        $sql='UPDATE users SET last_name=?,first_name=?,middle_name=?,name_suffix=?,full_name=?,nickname=?,email=?,mobile_no=?,birthdate=?,birthplace=?,credential_notes=?,short_bio=?';
        $values=[$lastName,$firstName,$middleName!==''?$middleName:null,$suffix!==''?$suffix:null,$fullName,$nickname!==''?$nickname:null,$email,$mobile!==''?$mobile:null,$birthdateValue,$birthplace!==''?$birthplace:null,$shortBio,$shortBio];
        if ($emailChanged) { $sql.=',email_verified_at=NULL'; }
        if ($avatarPath!==null) { $sql.=',avatar_path=?'; $values[]=$avatarPath; }
        if ($bannerPath!==null) { $sql.=',banner_path=?'; $values[]=$bannerPath; }
        if ($newPassword!=='') { $sql.=',password_hash=?'; $values[]=password_hash($newPassword,PASSWORD_DEFAULT); }
        $sql.=' WHERE id=?'; $values[]=$creatorId; $pdo->prepare($sql)->execute($values);
        // Replace the previous on-disk image only after the database points to the new file.
        foreach (['avatar'=>[$avatarPath,(string)($beforeProfile['avatar_path']??'')],'banner'=>[$bannerPath,(string)($beforeProfile['banner_path']??'')]] as $imageType=>$replacementPaths) {
            [$newImagePath,$oldImagePath]=$replacementPaths;
            if ($newImagePath===null || $oldImagePath==='') continue;
            $oldAbsolutePath=realpath(__DIR__.'/'.$oldImagePath);
            $uploadsRoot=realpath(__DIR__.'/creator');
            if ($uploadsRoot!==false && $oldAbsolutePath!==false && str_starts_with($oldAbsolutePath,$uploadsRoot.DIRECTORY_SEPARATOR) && basename(dirname($oldAbsolutePath))===$imageType && is_file($oldAbsolutePath)) { @unlink($oldAbsolutePath); }
        }
        $verificationEmailSent=true;
        if($emailChanged){
            $verificationCode=(string)random_int(100000,999999);
            $pdo->prepare('UPDATE email_verification_codes SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$creatorId]);
            $pdo->prepare('INSERT INTO email_verification_codes(user_id,code_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(), INTERVAL 10 MINUTE))')->execute([$creatorId,password_hash($verificationCode,PASSWORD_DEFAULT)]);
            $mail=$config['mail']??[];
            $smtpReady=!empty($mail['host'])&&!empty($mail['username'])&&!empty($mail['password'])&&!empty($mail['from']);
            $subject='Your Z.C. commonplace verification code';
            $body="Hello {$firstName},\n\nYour six-digit Z.C. commonplace email verification code is: {$verificationCode}\n\nThis code expires in 10 minutes. If you did not request this, you can ignore this email.";
            try{
                if($smtpReady && is_file(__DIR__.'/../vendor/autoload.php')){
                    require_once __DIR__.'/../vendor/autoload.php';
                    if(class_exists(\PHPMailer\PHPMailer\PHPMailer::class)){
                        $mailer=new \PHPMailer\PHPMailer\PHPMailer(true);
                        $mailer->isSMTP();$mailer->Host=(string)$mail['host'];$mailer->SMTPAuth=true;
                        $mailer->Username=(string)$mail['username'];$mailer->Password=(string)$mail['password'];
                        $mailer->Port=(int)($mail['port']??587);
                        $encryption=strtolower((string)($mail['encryption']??'tls'));
                        if($encryption==='ssl'||$encryption==='smtps')$mailer->SMTPSecure=\PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                        elseif($encryption==='tls'||$encryption==='starttls')$mailer->SMTPSecure=\PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                        $mailer->CharSet='UTF-8';$mailer->setFrom((string)$mail['from'],(string)($mail['from_name']??'Z.C. commonplace'));
                        $mailer->addAddress($email,$fullName);$mailer->Subject=$subject;$mailer->Body=$body;$verificationEmailSent=$mailer->send();
                    }else{$verificationEmailSent=false;}
                }else{
                    $from=(string)($mail['from']??'');
                    if($from!==''){$headers="From: ".$from."\r\nContent-Type: text/plain; charset=UTF-8";$verificationEmailSent=@mail($email,$subject,$body,$headers);}
                    else{$verificationEmailSent=false;}
                }
            }catch(Throwable $mailError){$verificationEmailSent=false;error_log('Creator email-change verification error: '.$mailError->getMessage());}
            if(!$verificationEmailSent){$pdo->prepare('UPDATE email_verification_codes SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$creatorId]);}
        }
        $user['full_name']=$fullName; $user['nickname']=$nickname; if ($avatarPath!==null) $user['creator_profile_photo']=$avatarPath; $_SESSION['user']=$user;
    } elseif ($section==='social') {
        $fields=['facebook_url','x_url','youtube_url','other_social_links'];
        $values=[];
        foreach ($fields as $field) $values[]=trim((string)($_POST[$field]??''));
        foreach (array_slice($values,0,3) as $url) {
            if ($url!=='' && !filter_var($url,FILTER_VALIDATE_URL)) {
                http_response_code(422); exit('Please enter valid social media URLs, including https://.');
            }
        }
        $pdo->prepare('UPDATE users SET facebook_url=?,x_url=?,youtube_url=?,other_social_links=? WHERE id=?')->execute([...$values,$creatorId]);
    } elseif ($section==='business') {
        $affiliate=trim((string)($_POST['affiliate_links']??''));
        $support=trim((string)($_POST['direct_support_url']??''));
        $commerce=trim((string)($_POST['ecommerce_url']??''));
        foreach ([$support,$commerce] as $url) {
            if ($url!=='' && !filter_var($url,FILTER_VALIDATE_URL)) {
                http_response_code(422); exit('Please enter valid URLs, including https://.');
            }
        }
        $pdo->prepare('UPDATE users SET affiliate_links=?,direct_support_url=?,ecommerce_url=? WHERE id=?')->execute([$affiliate,$support,$commerce,$creatorId]);
    } else {
        http_response_code(400); exit('Invalid profile section.');
    }
    if ($section==='identity') {
        $photoChanged=$avatarPath!==null || $bannerPath!==null;
        if($detailsChanged && $emailChanged && $passwordChanged && $photoChanged){
            $successMessages=['Your identity and other information has been successfully updated. Verify your email first and re-login using the updated credentials.'];
        }else{
            $successMessages=[];
            if($emailChanged)$successMessages[]='Your email has been successfully changed. Please verify again your email and re-login again.';
            if($emailChanged && !$verificationEmailSent)$successMessages[]='The verification code could not be emailed. Please contact the site administrator to resend it.';
            if($passwordChanged)$successMessages[]='The password has been successfully changed. You may need to re-login again.';
            if($avatarPath!==null)$successMessages[]='The Avatar photo has been successfully updated.';
            if($bannerPath!==null)$successMessages[]='The Banner photo has been successfully updated.';
            if($detailsChanged)$successMessages[]='Your account details has been successfully updated.';
            if(!$successMessages)$successMessages[]='Your account details has been successfully updated.';
        }
        $requiresRelogin=$emailChanged || $passwordChanged;
        if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH'])==='xmlhttprequest'){
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>true,'messages'=>$successMessages,'requires_relogin'=>$requiresRelogin,'requires_email_verification'=>$emailChanged,'email_verification_sent'=>$emailChanged && $verificationEmailSent,'email'=>$email]);
            exit;
        }
        $_SESSION['creator_profile_success']=['messages'=>$successMessages,'requires_relogin'=>$requiresRelogin];
        header('Location: workspace.php?page=my-profile'); exit;
    }
    if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH'])==='xmlhttprequest'){
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['success'=>true,'messages'=>['Profile section successfully updated.'],'requires_relogin'=>false]); exit;
    }
    header('Location: workspace.php?page=my-profile&profile_saved='.rawurlencode($section)); exit;
}
$profileStmt=$pdo->prepare('SELECT full_name,last_name,first_name,middle_name,name_suffix,nickname,birthdate,birthplace,email,mobile_no,credential_notes,email_verified_at,phone_verified_at,account_status,created_at,updated_at,avatar_path,banner_path,short_bio,facebook_url,x_url,youtube_url,other_social_links,affiliate_links,direct_support_url,ecommerce_url FROM users WHERE id=? LIMIT 1');
$profileStmt->execute([(int)$user['id']]);
$profile=$profileStmt->fetch() ?: $user;
// Backfill the edit form's structured name fields for older Creator records
// that predate the dedicated name columns. Prefer explicitly saved fields.
$legacyName=trim((string)($profile['full_name']??''));
if (empty($profile['last_name']) || empty($profile['first_name']) || (!array_key_exists('middle_name',$profile) || $profile['middle_name']===null)) {
    $legacyLast=''; $legacyFirst=''; $legacyMiddle=''; $legacySuffix='';
    if (str_contains($legacyName,',')) {
        [$legacyLast,$legacyGiven]=array_map('trim',explode(',',$legacyName,2));
        $nameParts=preg_split('/\\s+/',trim($legacyGiven)) ?: [];
        $suffixes=['jr','jr.','sr','sr.','ii','iii','iv','v'];
        if ($nameParts && in_array(strtolower((string)end($nameParts)),$suffixes,true)) $legacySuffix=(string)array_pop($nameParts);
        $legacyFirst=(string)array_shift($nameParts);
        $legacyMiddle=trim(implode(' ',$nameParts));
    } else {
        $nameParts=preg_split('/\\s+/', $legacyName) ?: [];
        if (count($nameParts)>1) {
            $legacyLast=(string)array_pop($nameParts);
            $legacyFirst=(string)array_shift($nameParts);
            $legacyMiddle=trim(implode(' ',$nameParts));
        } elseif ($nameParts) { $legacyFirst=(string)$nameParts[0]; }
    }
    if (empty($profile['last_name'])) $profile['last_name']=$legacyLast;
    if (empty($profile['first_name'])) $profile['first_name']=$legacyFirst;
    if (empty($profile['middle_name'])) $profile['middle_name']=$legacyMiddle;
    if (empty($profile['name_suffix'])) $profile['name_suffix']=$legacySuffix;
}
// Older profiles may have saved their biography only to credential_notes.
$identityBio=trim((string)($profile['short_bio']??''));
if ($identityBio==='') $identityBio=trim((string)($profile['credential_notes']??''));
$formatProfileDate=static function(?string $value, string $format='F j, Y'): string {
    if (!$value) return '—';
    $timestamp=strtotime($value);
    return $timestamp ? date($format,$timestamp) : '—';
};
$postsStmt=$pdo->prepare("SELECT c.title,c.slug,c.published_at,cat.name AS category_name FROM content c JOIN categories cat ON cat.id=c.category_id WHERE c.owner_id=? AND c.status='published' ORDER BY c.published_at DESC,c.updated_at DESC");
$postsStmt->execute([(int)$user['id']]);
$publishedPosts=$postsStmt->fetchAll();
$creatorSellerAccount=null;
$sellerTableExists=$pdo->query("SHOW TABLES LIKE 'marketplace_seller_accounts'")->fetchColumn();
if ($sellerTableExists) {
    $creatorSellerStmt=$pdo->prepare("SELECT * FROM marketplace_seller_accounts WHERE user_id=? ORDER BY id DESC LIMIT 1");
    $creatorSellerStmt->execute([(int)$user['id']]);
    $creatorSellerAccount=$creatorSellerStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$creatorSellerStatus=(string)($creatorSellerAccount['application_status']??'');
$creatorSellerProductActionError='';
$creatorSellerProductAddedSuccess=null;
$creatorSellerProductUpdatedSuccess=(string)($_SESSION['creator_seller_product_updated_success']??'');unset($_SESSION['creator_seller_product_updated_success']);
$creatorSellerProductsDeletedSuccess=null;
if(isset($_SESSION['creator_seller_products_deleted_success']) && is_array($_SESSION['creator_seller_products_deleted_success'])){
    $creatorSellerProductsDeletedSuccess=$_SESSION['creator_seller_products_deleted_success'];
    unset($_SESSION['creator_seller_products_deleted_success']);
}
$creatorSellerProductModalReopen=false;
if ($_SERVER['REQUEST_METHOD']==='POST' && in_array((string)($_POST['action']??''),['creator_add_marketplace_product','creator_update_marketplace_product','creator_delete_marketplace_products'],true)) {
    verify_csrf();
    try {
        if (!$creatorSellerAccount || $creatorSellerStatus!=='Active' || (int)$creatorSellerAccount['user_id']!==(int)$user['id']) throw new RuntimeException('Your active Seller Account could not be verified.');
        if (($_POST['action']??'')==='creator_update_marketplace_product') {
            $creatorSellerProductModalReopen=true;
            $productId=(int)($_POST['product_id']??0);
            $owned=$pdo->prepare('SELECT id,product_code,photo_path FROM marketplace_products WHERE id=? AND seller_account_id=? LIMIT 1');
            $owned->execute([$productId,(int)$creatorSellerAccount['id']]);
            $existing=$owned->fetch(PDO::FETCH_ASSOC);
            if(!$existing)throw new RuntimeException('The selected product could not be verified in your Seller Account.');
            $productName=trim((string)($_POST['product_name']??''));$brand=trim((string)($_POST['brand']??''));$model=trim((string)($_POST['model']??''));
            $uom=trim((string)($_POST['uom']??''));$description=trim((string)($_POST['description']??''));
            $categoryId=(int)($_POST['category_id']??0);$subcategoryId=(int)($_POST['subcategory_id']??0);
            if($productName===''||$brand===''||$model===''||$uom===''||$description==='')throw new RuntimeException('Product Name, Category, Brand, Model, UOM, and Description are required.');
            $categoryCheck=$pdo->prepare("SELECT id FROM marketplace_categories WHERE id=? AND (parent_id IS NULL OR parent_id=0) LIMIT 1");$categoryCheck->execute([$categoryId]);
            if(!$categoryCheck->fetchColumn())throw new RuntimeException('Please select a valid product category.');
            $subcategoryCheck=$pdo->prepare("SELECT id FROM marketplace_categories WHERE id=? AND parent_id=? LIMIT 1");$subcategoryCheck->execute([$subcategoryId,$categoryId]);
            if(!$subcategoryCheck->fetchColumn())throw new RuntimeException('Please select a valid subcategory under the selected category.');
            $retailInput=trim((string)($_POST['retail_price']??''));if($retailInput==='')throw new RuntimeException('Please enter the Retail Price.');
            $retail=max(0,(float)str_replace(',','',$retailInput));$discountType=(string)($_POST['discount_type']??'none');
            $discountValue=max(0,(float)str_replace([',','%'],'',(string)($_POST['discount_value']??'0')));
            if(!in_array($discountType,['none','fixed','percentage'],true))throw new RuntimeException('Select a valid discount type.');
            if($discountType==='percentage'&&$discountValue>100)throw new RuntimeException('Percentage discount cannot exceed 100%.');
            if($discountType==='fixed'&&$discountValue>$retail)throw new RuntimeException('Fixed discount cannot exceed the Retail Price.');
            $discountAmount=$discountType==='percentage'?$retail*$discountValue/100:($discountType==='fixed'?$discountValue:0);$selling=round(max(0,$retail-$discountAmount),2);
            $status=in_array((string)($_POST['product_status']??'Active'),['Active','Discontinued','Draft'],true)?(string)$_POST['product_status']:'Active';
            $weight=max(0,(float)($_POST['weight']??0));$weightUnit=trim((string)($_POST['weight_unit']??''));$length=max(0,(float)($_POST['physical_length']??0));$width=max(0,(float)($_POST['physical_width']??0));$dimensionUnit=trim((string)($_POST['physical_dimension_unit']??''));
            $pdo->prepare('UPDATE marketplace_products SET category_id=?,subcategory_id=?,product_name=?,brand=?,model=?,description=?,uom=?,retail_price=?,discount_type=?,discount_value=?,selling_price=?,product_status=?,weight=?,weight_unit=?,length=?,width=?,dimension_unit=? WHERE id=? AND seller_account_id=?')->execute([$categoryId,$subcategoryId,$productName,$brand,$model,$description,$uom,$retail,$discountType,$discountValue,$selling,$status,$weight,$weightUnit?:null,$length,$width,$dimensionUnit?:null,$productId,(int)$creatorSellerAccount['id']]);
            $pdo->prepare('UPDATE marketplace_inventory SET retail_price=?,unit_price=?,selling_price=? WHERE product_id=?')->execute([$retail,$selling,$selling,$productId]);
            $mainFiles=$_FILES['main_photos']??null;$photoList=[];$allowedMime=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/avif'=>'avif'];
            if($mainFiles&&isset($mainFiles['name'])&&is_array($mainFiles['name']))foreach($mainFiles['name'] as $idx=>$original){if(trim((string)$original)==='')continue;$file=['name'=>$original,'tmp_name'=>$mainFiles['tmp_name'][$idx]??'','size'=>$mainFiles['size'][$idx]??0,'error'=>$mainFiles['error'][$idx]??UPLOAD_ERR_NO_FILE];if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||(int)$file['size']>5*1024*1024)throw new RuntimeException('Each photo must be no larger than 5 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);if(!isset($allowedMime[$mime]))throw new RuntimeException('Photos must be JPG, JPEG, PNG, WEBP, or AVIF.');$photoList[]=['file'=>$file,'ext'=>$allowedMime[$mime]];}
            // Use the Creator's complete name in both photo folder paths.
            $creatorFolderParts=array_values(array_filter([
                $creatorPathToken((string)($profile['first_name']??'')),
                $creatorPathToken((string)($profile['middle_name']??'')),
                $creatorPathToken((string)($profile['last_name']??'')),
                $creatorPathToken((string)($profile['name_suffix']??''))
            ],static fn($part)=>$part!==''));
            $creatorFolder=implode('_',$creatorFolderParts)?:'creator_'.$user['id'];
            $removedMainPaths=array_values(array_filter(explode('|',(string)($_POST['removed_main_photos']??'')),static fn($v)=>$v!==''));
            $currentPhotoStmt=$pdo->prepare('SELECT photo_path FROM marketplace_product_photos WHERE product_id=? ORDER BY sort_order ASC,id ASC');$currentPhotoStmt->execute([$productId]);$currentMainPaths=array_map('strval',$currentPhotoStmt->fetchAll(PDO::FETCH_COLUMN));if(!$currentMainPaths&&!empty($existing['photo_path']))$currentMainPaths[]=(string)$existing['photo_path'];
            $removedMainPaths=array_values(array_intersect($removedMainPaths,$currentMainPaths));
            // Selecting any new main photo means replace the product's complete Main Photos set.
            // A removal-only edit continues to retain every photo not explicitly removed.
            $replaceMainPhotos=count($photoList)>0;
            $keptMainPaths=$replaceMainPhotos?[]:array_values(array_filter($currentMainPaths,static fn($path)=>!in_array($path,$removedMainPaths,true)));
            $availablePhotoSlots=$replaceMainPhotos?5:max(0,5-count($keptMainPaths));
            if(count($photoList)>$availablePhotoSlots)throw new RuntimeException('Upload up to '.$availablePhotoSlots.' New Photo(s), based on the available spaces among the 5 Main Photos. Each photo must be no larger than 5 MB.');
            if($removedMainPaths||$photoList){
                $folder=__DIR__.'/products/products/users/Main Photos/'.(string)$existing['product_code'].'_'.$creatorFolder;
                if(!is_dir($folder)&&!mkdir($folder,0755,true)&&!is_dir($folder))throw new RuntimeException('Unable to create the Main Photos upload folder.');
                $oldFolderFiles=[];
                if($replaceMainPhotos){
                    $legacyFolder=__DIR__.'/products/products/users/Main Photos/'.(string)$existing['product_code'].'_'.(int)$user['id'];
                    foreach(array_unique([$folder,$legacyFolder]) as $cleanupFolder){
                        if(is_dir($cleanupFolder)){
                            foreach(new DirectoryIterator($cleanupFolder) as $entry){
                                if($entry->isFile()&&!$entry->isLink())$oldFolderFiles[]=$entry->getPathname();
                            }
                        }
                    }
                }
                $newPhotoRows=[];$sort=0;
                foreach($keptMainPaths as $path)$newPhotoRows[]=$path;
                foreach($photoList as $photo){
                    $filename='main_'.bin2hex(random_bytes(6)).'.'.$photo['ext'];$absolute=$folder.'/'.$filename;
                    if(!move_uploaded_file($photo['file']['tmp_name'],$absolute))throw new RuntimeException('Unable to save a main product photo.');
                    $relative='products/products/users/Main Photos/'.(string)$existing['product_code'].'_'.$creatorFolder.'/'.$filename;
                    $newPhotoRows[]=$relative;
                }
                $pdo->prepare('DELETE FROM marketplace_product_photos WHERE product_id=?')->execute([$productId]);
                foreach($newPhotoRows as $path)$pdo->prepare('INSERT INTO marketplace_product_photos(product_id,photo_path,sort_order) VALUES(?,?,?)')->execute([$productId,$path,$sort++]);
                $pathsToRemove=$replaceMainPhotos?$currentMainPaths:$removedMainPaths;
                foreach($pathsToRemove as $path){$absolute=realpath(__DIR__.'/'.$path);$root=realpath(__DIR__.'/products/products/users/Main Photos');if($root!==false&&$absolute!==false&&str_starts_with($absolute,$root.DIRECTORY_SEPARATOR)&&is_file($absolute))@unlink($absolute);}
                foreach($oldFolderFiles as $oldFile)if(is_file($oldFile))@unlink($oldFile);
                $firstPhoto=$pdo->prepare('SELECT photo_path FROM marketplace_product_photos WHERE product_id=? ORDER BY sort_order,id LIMIT 1');$firstPhoto->execute([$productId]);
                $pdo->prepare('UPDATE marketplace_products SET photo_path=? WHERE id=?')->execute([$firstPhoto->fetchColumn()?:null,$productId]);
            }
            // Update existing variation details and replace variation photo files only when a new photo is uploaded.
            // Variation photos use the same product-code + Creator-name folder as main photos.
            $variationDirectory=__DIR__.'/products/products/users/Variation Photos/'.(string)$existing['product_code'].'_'.$creatorFolder;
            $variationRelativeDirectory='products/products/users/Variation Photos/'.(string)$existing['product_code'].'_'.$creatorFolder;
            $variationRows=$_POST['variations']??[];$variationUploads=$_FILES['variation_photos']??null;
            if(!is_array($variationRows))$variationRows=[];
            $existingVariationStmt=$pdo->prepare('SELECT id,photo_path FROM marketplace_product_variations WHERE id=? AND product_id=? LIMIT 1');
            $updateVariationStmt=$pdo->prepare('UPDATE marketplace_product_variations SET variation_label=?,attributes_json=?,photo_path=? WHERE id=? AND product_id=?');
            $insertVariationStmt=$pdo->prepare('INSERT INTO marketplace_product_variations(product_id,variation_label,attributes_json,photo_path,sort_order) VALUES(?,?,?,?,?)');
            foreach($variationRows as $idx=>$row){
                if(!is_array($row))continue;
                $attrs=[];foreach(['color','size','storage','type','length','length_unit','width','width_unit','height','height_unit','diameter','diameter_unit','others'] as $key)$attrs[$key]=trim((string)($row[$key]??''));
                $hasValue=(bool)array_filter($attrs,static fn($v)=>$v!=='');
                $variationId=max(0,(int)($row['variation_id']??0));
                $upload=null;
                if($variationUploads&&isset($variationUploads['error'][$idx])&&$variationUploads['error'][$idx]!==UPLOAD_ERR_NO_FILE){
                    $file=['name'=>$variationUploads['name'][$idx]??'','tmp_name'=>$variationUploads['tmp_name'][$idx]??'','size'=>$variationUploads['size'][$idx]??0,'error'=>$variationUploads['error'][$idx]??UPLOAD_ERR_NO_FILE];
                    if($file['error']!==UPLOAD_ERR_OK||(int)$file['size']>5*1024*1024)throw new RuntimeException('Each variation photo must be no larger than 5 MB.');
                    $mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);if(!isset($allowedMime[$mime]))throw new RuntimeException('Variation photos must be JPG, JPEG, PNG, WEBP, or AVIF.');
                    $upload=['file'=>$file,'ext'=>$allowedMime[$mime]];
                }
                if(!$hasValue&&!$upload)continue;
                $label=implode(' / ',array_filter([$attrs['color'],$attrs['size'],$attrs['storage'],$attrs['type'],$attrs['others']]));if($label==='')$label='Custom variation';
                $oldVariation=null;
                if($variationId){$existingVariationStmt->execute([$variationId,$productId]);$oldVariation=$existingVariationStmt->fetch(PDO::FETCH_ASSOC);if(!$oldVariation)throw new RuntimeException('A product variation could not be verified.');}
                $photoPath=$oldVariation?(string)($oldVariation['photo_path']??''):'';
                $oldPhotoAbsolute=null;
                if($upload){
                    if(!is_dir($variationDirectory)&&!mkdir($variationDirectory,0755,true)&&!is_dir($variationDirectory))throw new RuntimeException('Unable to create the Variation Photos upload folder.');
                    $filename='variation_'.str_pad((string)($idx+1),2,'0',STR_PAD_LEFT).'_'.bin2hex(random_bytes(4)).'.'.$upload['ext'];
                    $newAbsolute=$variationDirectory.'/'.$filename;
                    if(!move_uploaded_file($upload['file']['tmp_name'],$newAbsolute))throw new RuntimeException('Unable to save a variation photo.');
                    $photoPath=$variationRelativeDirectory.'/'.$filename;
                    if($oldVariation&&!empty($oldVariation['photo_path'])){$candidate=realpath(__DIR__.'/'.$oldVariation['photo_path']);$root=realpath(__DIR__.'/products/products/users/Variation Photos');if($root!==false&&$candidate!==false&&str_starts_with($candidate,$root.DIRECTORY_SEPARATOR)&&is_file($candidate))$oldPhotoAbsolute=$candidate;}
                }
                $attributesJson=json_encode($attrs,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                if($oldVariation)$updateVariationStmt->execute([$label,$attributesJson,$photoPath!==''?$photoPath:null,$variationId,$productId]);
                else $insertVariationStmt->execute([$productId,$label,$attributesJson,$photoPath!==''?$photoPath:null,(int)$idx]);
                if($oldPhotoAbsolute!==null&&is_file($oldPhotoAbsolute))@unlink($oldPhotoAbsolute);
            }
            $creatorSellerProductModalReopen=false;
            $_SESSION['creator_seller_product_updated_success']='Product successfully updated.';
            header('Location: workspace.php?page=my-seller-page&seller_section=my-products');exit;
        } elseif (($_POST['action']??'')==='creator_add_marketplace_product') {
            $creatorSellerProductModalReopen=true;
            $productName=trim((string)($_POST['product_name']??''));
            $brand=trim((string)($_POST['brand']??''));$model=trim((string)($_POST['model']??''));
            $uom=trim((string)($_POST['uom']??''));$description=trim((string)($_POST['description']??''));
            if($productName===''||$brand===''||$model===''||$uom===''||$description==='')throw new RuntimeException('Product Name, Category, Brand, Model, UOM, and Description are required.');
            if(mb_strlen($productName)>220||mb_strlen($brand)>140||mb_strlen($model)>140)throw new RuntimeException('One or more product information fields exceed their allowed length.');
            $categoryId=(int)($_POST['category_id']??0);$subcategoryId=(int)($_POST['subcategory_id']??0);
            $categoryCheck=$pdo->prepare("SELECT id FROM marketplace_categories WHERE id=? AND (parent_id IS NULL OR parent_id=0) LIMIT 1");$categoryCheck->execute([$categoryId]);
            if(!$categoryCheck->fetchColumn())throw new RuntimeException('Please select a valid product category.');
            $subcategoryCheck=$pdo->prepare("SELECT id FROM marketplace_categories WHERE id=? AND parent_id=? LIMIT 1");$subcategoryCheck->execute([$subcategoryId,$categoryId]);
            if(!$subcategoryCheck->fetchColumn())throw new RuntimeException('Please select a valid subcategory under the selected category.');
            $retailInput=trim((string)($_POST['retail_price']??''));if($retailInput==='')throw new RuntimeException('Please enter the Retail Price.');$retail=max(0,(float)str_replace(',','',$retailInput));
            $discountType=(string)($_POST['discount_type']??'none');$discountValue=max(0,(float)str_replace([',','%'],'',(string)($_POST['discount_value']??'0')));
            if(!in_array($discountType,['none','fixed','percentage'],true))throw new RuntimeException('Select a valid discount type.');
            if($discountType==='percentage'&&$discountValue>100)throw new RuntimeException('Percentage discount cannot exceed 100%.');
            if($discountType==='fixed'&&$discountValue>$retail)throw new RuntimeException('Fixed discount cannot exceed the Retail Price.');
            $discountAmount=$discountType==='percentage'?$retail*$discountValue/100:($discountType==='fixed'?$discountValue:0);
            $selling=round(max(0,$retail-$discountAmount),2);
            $status=in_array((string)($_POST['product_status']??'Active'),['Active','Discontinued','Draft'],true)?(string)$_POST['product_status']:'Active';
            $batch='';$weight=max(0,(float)($_POST['weight']??0));$weightUnit=trim((string)($_POST['weight_unit']??''));
            $length=max(0,(float)($_POST['physical_length']??0));$width=max(0,(float)($_POST['physical_width']??0));$dimensionUnit=trim((string)($_POST['physical_dimension_unit']??''));
            $creatorFirst=trim((string)($profile['first_name']??''));$creatorMiddle=trim((string)($profile['middle_name']??''));$creatorLast=trim((string)($profile['last_name']??''));$creatorSuffix=trim((string)($profile['name_suffix']??''));
            $folderToken=static function(string $v):string{$v=function_exists('iconv')?(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$v)?:$v):$v;return trim(preg_replace('/[^A-Za-z0-9]+/','_',strtolower($v)),'_');};
            $creatorFolder=implode('_',array_filter([$creatorFirst,$creatorMiddle,$creatorLast,$creatorSuffix],static fn($v)=>$v!==''));$creatorFolder=$folderToken($creatorFolder)?:'creator_'.$user['id'];
            $mainFiles=$_FILES['main_photos']??null;
            if(!$mainFiles||!isset($mainFiles['name'])||!is_array($mainFiles['name']))throw new RuntimeException('Upload 1 to 5 main product photos.');
            $mainCount=count(array_filter($mainFiles['name'],static fn($v)=>trim((string)$v)!==''));if($mainCount<1||$mainCount>5)throw new RuntimeException('Upload at least 1 and no more than 5 main product photos.');
            $allowedMime=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/avif'=>'avif'];
            $validateUpload=static function(array $file)use($allowedMime):string{if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new RuntimeException('A selected photo could not be uploaded.');if((int)$file['size']>=5*1024*1024)throw new RuntimeException('Each main product photo must be under 5 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);if(!isset($allowedMime[$mime]))throw new RuntimeException('Photos must be JPG, JPEG, PNG, WEBP, or AVIF.');return $allowedMime[$mime];};
            $mainUploadList=[];foreach($mainFiles['name'] as $idx=>$original){if(trim((string)$original)==='')continue;$file=['name'=>$original,'tmp_name'=>$mainFiles['tmp_name'][$idx]??'','size'=>$mainFiles['size'][$idx]??0,'error'=>$mainFiles['error'][$idx]??UPLOAD_ERR_NO_FILE];$ext=$validateUpload($file);$mainUploadList[]=['file'=>$file,'ext'=>$ext];}
            $variationRows=$_POST['variations']??[];if(!is_array($variationRows))$variationRows=[];
            $variationUploads=$_FILES['variation_photos']??null;$preparedVariations=[];
            foreach($variationRows as $idx=>$row){if(!is_array($row))continue;$attrs=[];foreach(['color','size','storage','type','length','length_unit','width','width_unit','height','height_unit','diameter','diameter_unit','others'] as $key)$attrs[$key]=trim((string)($row[$key]??''));$hasValue=(bool)array_filter($attrs,static fn($v)=>$v!=='');$photo=null;if($variationUploads&&isset($variationUploads['error'][$idx])&&$variationUploads['error'][$idx]!==UPLOAD_ERR_NO_FILE){$file=['name'=>$variationUploads['name'][$idx]??'','tmp_name'=>$variationUploads['tmp_name'][$idx]??'','size'=>$variationUploads['size'][$idx]??0,'error'=>$variationUploads['error'][$idx]??UPLOAD_ERR_NO_FILE];$photo=['file'=>$file,'ext'=>$validateUpload($file)];}$hasValue=$hasValue||$photo!==null;if(!$hasValue)continue;if($photo===null)throw new RuntimeException('Upload a separate photo for every product variation row.');$label=implode(' / ',array_filter([$attrs['color'],$attrs['size'],$attrs['storage'],$attrs['type'],$attrs['others']]));$preparedVariations[]=['attrs'=>$attrs,'label'=>$label!==''?$label:'Custom variation','photo'=>$photo];}
            $productCode='';$barcode='';$codeAlphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
            for($attempt=0;$attempt<20;$attempt++){$suffix='';for($j=0;$j<8;$j++)$suffix.=$codeAlphabet[random_int(0,strlen($codeAlphabet)-1)];$candidate='PROD_'.date('Y').$suffix;$check=$pdo->prepare('SELECT id FROM marketplace_products WHERE product_code=? LIMIT 1');$check->execute([$candidate]);if(!$check->fetchColumn()){$productCode=$candidate;break;}}
            if($productCode==='')throw new RuntimeException('Unable to generate a unique Product Code. Please try again.');
            for($attempt=0;$attempt<20;$attempt++){$candidate='BC';for($j=0;$j<12;$j++)$candidate.=(string)random_int(0,9);$check=$pdo->prepare('SELECT id FROM marketplace_products WHERE barcode_value=? LIMIT 1');$check->execute([$candidate]);if(!$check->fetchColumn()){$barcode=$candidate;break;}}
            if($barcode==='')throw new RuntimeException('Unable to generate a unique Barcode. Please try again.');
            $baseDirectory=__DIR__.'/products/products/users';$mainDirectory=$baseDirectory.'/Main Photos/'.$productCode.'_'.$creatorFolder;$variationDirectory=$baseDirectory.'/Variation Photos/'.$productCode.'_'.$creatorFolder;
            $savedAbsolute=[];$savedRelative=[];
            $pdo->beginTransaction();
            try{
                $insert=$pdo->prepare("INSERT INTO marketplace_products (category_id,subcategory_id,seller_account_id,product_name,product_code,barcode_value,brand,model,description,uom,retail_price,discount_type,discount_value,selling_price,product_status,batch_number,weight,weight_unit,length,width,dimension_unit) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $insert->execute([$categoryId,$subcategoryId,(int)$creatorSellerAccount['id'],$productName,$productCode,$barcode,$brand,$model,$description,$uom,$retail,$discountType,$discountValue,$selling,$status,$batch!==''?$batch:null,$weight,$weightUnit!==''?$weightUnit:null,$length,$width,$dimensionUnit!==''?$dimensionUnit:null]);
                $productId=(int)$pdo->lastInsertId();
                foreach($mainUploadList as $idx=>$upload){if(!is_dir($mainDirectory)&&!mkdir($mainDirectory,0755,true)&&!is_dir($mainDirectory))throw new RuntimeException('Unable to create the Main Photos upload folder.');$filename='main_'.str_pad((string)($idx+1),2,'0',STR_PAD_LEFT).'.'.$upload['ext'];$absolute=$mainDirectory.'/'.$filename;if(!move_uploaded_file($upload['file']['tmp_name'],$absolute))throw new RuntimeException('Unable to save a main product photo.');$savedAbsolute[]=$absolute;$relative='products/products/users/Main Photos/'.$productCode.'_'.$creatorFolder.'/'.$filename;$savedRelative[]=$relative;$pdo->prepare('INSERT INTO marketplace_product_photos(product_id,photo_path,sort_order) VALUES(?,?,?)')->execute([$productId,$relative,$idx]);if($idx===0)$pdo->prepare('UPDATE marketplace_products SET photo_path=? WHERE id=?')->execute([$relative,$productId]);}
                foreach($preparedVariations as $idx=>$variation){$photoPath=null;if($variation['photo']){if(!is_dir($variationDirectory)&&!mkdir($variationDirectory,0755,true)&&!is_dir($variationDirectory))throw new RuntimeException('Unable to create the Variation Photos upload folder.');$filename='variation_'.str_pad((string)($idx+1),2,'0',STR_PAD_LEFT).'.'.$variation['photo']['ext'];$absolute=$variationDirectory.'/'.$filename;if(!move_uploaded_file($variation['photo']['file']['tmp_name'],$absolute))throw new RuntimeException('Unable to save a variation photo.');$savedAbsolute[]=$absolute;$photoPath='products/products/users/Variation Photos/'.$productCode.'_'.$creatorFolder.'/'.$filename;}$pdo->prepare('INSERT INTO marketplace_product_variations(product_id,variation_label,attributes_json,photo_path,sort_order) VALUES(?,?,?,?,?)')->execute([$productId,$variation['label'],json_encode($variation['attrs'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$photoPath,$idx]);}
$meta=$pdo->prepare('SELECT retail_price,selling_price,supply_chain_entity FROM marketplace_products WHERE id=?');$meta->execute([$productId]);$pm=$meta->fetch(PDO::FETCH_ASSOC)?:[];
$inv=$pdo->prepare("INSERT INTO marketplace_inventory(product_id,variation_id,sku,batch_number,added_quantity,supply_chain_type,stock_on_hand,sold,tax_rate,vat_rate,percentage_tax_rate,income_tax_rate,withholding_tax_rate,other_tax_rate,unit_price,retail_price,selling_price,stock_value,status,storage_location,reorder_point,reorder_quantity,average_daily_usage,max_daily_usage,average_lead_time,max_lead_time,safety_stock_level,target_stock_level,on_order_stock,backorders,expiration_date,stock_status,last_updated_details,latest_loaded) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
$vv=$pdo->prepare('SELECT id,sort_order FROM marketplace_product_variations WHERE product_id=? ORDER BY sort_order,id');$vv->execute([$productId]);$vr=$vv->fetchAll(PDO::FETCH_ASSOC)?:[['id'=>null,'sort_order'=>0]];
foreach($vr as $one){$suffix=$one['id']!==null?'-V'.str_pad((string)((int)$one['sort_order']+1),2,'0',STR_PAD_LEFT):'';$inv->execute([$productId,$one['id']!==null?(int)$one['id']:null,'INV-'.strtoupper(bin2hex(random_bytes(8))),substr($productCode.$suffix,0,100),0,trim((string)($pm['supply_chain_entity']??''))?:'Manufacturer',0,0,0,0,0,0,0,0,(float)($pm['selling_price']??0),(float)($pm['retail_price']??0),(float)($pm['selling_price']??0),0,'Sufficient',null,0,0,0,0,0,0,0,0,0,0,null,'Out of Stock','Automatically created with seller product']);}

                $pdo->commit();
            }catch(Throwable $saveError){if($pdo->inTransaction())$pdo->rollBack();foreach($savedAbsolute as $filePath)if(is_file($filePath))@unlink($filePath);throw $saveError;}
            $creatorSellerProductModalReopen=false;$creatorSellerProductAddedSuccess=['product_id'=>$productCode,'barcode'=>$barcode,'product_name'=>$productName,'brand'=>$brand,'model'=>$model];
        } else {
            $ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['selected_products']??[])),static fn(int $id):bool=>$id>0)));
            if(!$ids)throw new RuntimeException('Select at least one product to delete.');
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $ownedLookup=$pdo->prepare("SELECT id,product_name,product_code,barcode_value FROM marketplace_products WHERE seller_account_id=? AND id IN ($marks)");
            $ownedLookup->execute(array_merge([(int)$creatorSellerAccount['id']],$ids));
            $ownedProducts=$ownedLookup->fetchAll(PDO::FETCH_ASSOC);
            if(!$ownedProducts)throw new RuntimeException('No selected products belong to your Seller Account.');
            $ownedIds=array_map(static fn(array $row):int=>(int)$row['id'],$ownedProducts);
            $ownedMarks=implode(',',array_fill(0,count($ownedIds),'?'));
            $variationStmt=$pdo->prepare("SELECT variation_label,attributes_json FROM marketplace_product_variations WHERE product_id=? ORDER BY sort_order ASC,id ASC");
            $photoStmt=$pdo->prepare("SELECT photo_path FROM marketplace_product_photos WHERE product_id=?");
            $variationPhotoStmt=$pdo->prepare("SELECT photo_path FROM marketplace_product_variations WHERE product_id=? AND COALESCE(photo_path,'')<>''");
            $deleteSummary=[];$photoPaths=[];$productCodes=[];
            foreach($ownedProducts as $ownedProduct){
                $productId=(int)$ownedProduct['id'];
                $variationStmt->execute([$productId]);$variationLabels=[];
                foreach($variationStmt->fetchAll(PDO::FETCH_ASSOC) as $variationRow){
                    $label=trim((string)($variationRow['variation_label']??''));
                    if($label===''){
                        $attrs=json_decode((string)($variationRow['attributes_json']??''),true);
                        if(is_array($attrs))$label=implode(' / ',array_filter(array_map(static fn($v):string=>is_scalar($v)?trim((string)$v):'',array_values($attrs))));
                    }
                    if($label!=='')$variationLabels[]=$label;
                }
                $photoStmt->execute([$productId]);foreach($photoStmt->fetchAll(PDO::FETCH_COLUMN) as $path)if(is_string($path)&&$path!=='')$photoPaths[]=$path;
                $variationPhotoStmt->execute([$productId]);foreach($variationPhotoStmt->fetchAll(PDO::FETCH_COLUMN) as $path)if(is_string($path)&&$path!=='')$photoPaths[]=$path;
                $productCode=trim((string)($ownedProduct['product_code']??''));if($productCode!=='')$productCodes[]=$productCode;
                $deleteSummary[]=[
                    'product_name'=>(string)$ownedProduct['product_name'],
                    'product_id_barcode'=>trim((string)($ownedProduct['product_code']??'')).(!empty($ownedProduct['barcode_value'])?' / '.trim((string)$ownedProduct['barcode_value']):''),
                    'variation'=>$variationLabels?implode(', ',$variationLabels):'—'
                ];
            }
            $pdo->beginTransaction();
            try {
                $purchaseIds=$pdo->prepare("SELECT DISTINCT purchase_id FROM marketplace_purchase_items WHERE product_id IN ($ownedMarks)");
                $purchaseIds->execute($ownedIds);$related=array_map('intval',$purchaseIds->fetchAll(PDO::FETCH_COLUMN));
                $pdo->prepare("DELETE FROM marketplace_purchase_items WHERE product_id IN ($ownedMarks)")->execute($ownedIds);
                if($related){$pm=implode(',',array_fill(0,count($related),'?'));$pdo->prepare("UPDATE marketplace_purchases pu SET net_income=(SELECT COALESCE(SUM(pi.total_price),0) FROM marketplace_purchase_items pi WHERE pi.purchase_id=pu.id) WHERE pu.id IN ($pm)")->execute($related);}
                $pdo->prepare("DELETE FROM marketplace_products WHERE seller_account_id=? AND id IN ($ownedMarks)")->execute(array_merge([(int)$creatorSellerAccount['id']],$ownedIds));
                $pdo->commit();
            }catch(Throwable $deleteError){if($pdo->inTransaction())$pdo->rollBack();throw $deleteError;}
            // After the database transaction succeeds, remove each deleted product's photo files
            // and its corresponding product folder under both Main Photos and Variation Photos.
            $uploadRoot=realpath(__DIR__.'/products/products/users');
            $mainPhotosRoot=$uploadRoot?realpath($uploadRoot.'/Main Photos'):false;
            $variationPhotosRoot=$uploadRoot?realpath($uploadRoot.'/Variation Photos'):false;
            $safePhotoDirectory=static function(string $relativePath) use ($uploadRoot,$mainPhotosRoot,$variationPhotosRoot):?string {
                if(!$uploadRoot)return null;
                $normalized=ltrim(str_replace('\\','/',$relativePath),'/');
                $absolute=__DIR__.'/'.$normalized;
                $directory=realpath(dirname($absolute));
                if(!$directory || !is_dir($directory))return null;
                $allowed=false;
                foreach([$mainPhotosRoot,$variationPhotosRoot] as $root){
                    if($root && ($directory===$root || str_starts_with($directory,$root.DIRECTORY_SEPARATOR))){$allowed=true;break;}
                }
                return $allowed?$directory:null;
            };
            $removeTree=static function(string $directory,string $allowedRoot) use (&$removeTree):void {
                $real=realpath($directory);$root=realpath($allowedRoot);
                if(!$real || !$root || !is_dir($real) || $real===$root || !str_starts_with($real,$root.DIRECTORY_SEPARATOR))return;
                foreach(scandir($real)?:[] as $entry){
                    if($entry==='.'||$entry==='..')continue;
                    $item=$real.DIRECTORY_SEPARATOR.$entry;
                    if(is_dir($item) && !is_link($item))$removeTree($item,$root);
                    else @unlink($item);
                }
                @rmdir($real);
            };
            $productPhotoDirectories=[];
            foreach(array_unique($photoPaths) as $photoPath){
                $directory=$safePhotoDirectory((string)$photoPath);
                if($directory)$productPhotoDirectories[$directory]=true;
            }
            foreach(array_unique($productCodes) as $productCode){
                foreach([
                    [$mainPhotosRoot,'Main Photos'],
                    [$variationPhotosRoot,'Variation Photos']
                ] as [$photoRoot,$folderName]){
                    if(!$photoRoot)continue;
                    $expected=realpath($photoRoot.'/'.$productCode.'_'.$creatorFolder);
                    if($expected && is_dir($expected) && str_starts_with($expected,$photoRoot.DIRECTORY_SEPARATOR))$productPhotoDirectories[$expected]=true;
                }
            }
            foreach(array_keys($productPhotoDirectories) as $directory){
                $root=str_starts_with($directory,(string)$mainPhotosRoot.DIRECTORY_SEPARATOR)?(string)$mainPhotosRoot:(string)$variationPhotosRoot;
                $removeTree($directory,$root);
            }
            $_SESSION['creator_seller_products_deleted_success']=$deleteSummary;
            header('Location: workspace.php?page=my-seller-page&seller_section=my-products');exit;
        }
    } catch(Throwable $error) {$creatorSellerProductActionError=$error->getMessage();}
}
if($_SERVER['REQUEST_METHOD']==='POST'&&in_array((string)($_POST['action']??''),['creator_inventory_save','creator_inventory_delete'],true)){
verify_csrf();try{
if(!$creatorSellerAccount||$creatorSellerStatus!=='Active'||(int)$creatorSellerAccount['user_id']!==(int)$user['id'])throw new RuntimeException('Your active Seller Account could not be verified.');$sid=(int)$creatorSellerAccount['id'];
if(($_POST['action']??'')==='creator_inventory_delete'){$ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['selected_inventory']??[])),static fn($n)=>$n>0)));if(!$ids)throw new RuntimeException('Select at least one inventory record to delete.');$marks=implode(',',array_fill(0,count($ids),'?'));$q=$pdo->prepare("SELECT i.id,p.product_name,p.product_code FROM marketplace_inventory i JOIN marketplace_products p ON p.id=i.product_id WHERE p.seller_account_id=? AND i.id IN ($marks) ORDER BY p.product_name,i.id");$q->execute(array_merge([$sid],$ids));$details=$q->fetchAll(PDO::FETCH_ASSOC);if(!$details)throw new RuntimeException('No selected inventory records belong to your Seller Account.');$owned=array_map(static fn(array $row):int=>(int)$row['id'],$details);$marks=implode(',',array_fill(0,count($owned),'?'));$d=$pdo->prepare("DELETE i FROM marketplace_inventory i JOIN marketplace_products p ON p.id=i.product_id WHERE p.seller_account_id=? AND i.id IN ($marks)");$d->execute(array_merge([$sid],$owned));$_SESSION['creator_inventory_deleted_count']=count($owned);$_SESSION['creator_inventory_deleted_details']=$details;header('Location: workspace.php?page=my-seller-page&seller_section=my-inventory');exit;}
$iid=max(0,(int)($_POST['inventory_id']??0));$pid=max(0,(int)($_POST['inventory_product_id']??0));$vid=max(0,(int)($_POST['inventory_variation_id']??0));$q=$pdo->prepare('SELECT id,product_name,product_code,retail_price,selling_price,supply_chain_entity FROM marketplace_products WHERE id=? AND seller_account_id=?');$q->execute([$pid,$sid]);$p=$q->fetch(PDO::FETCH_ASSOC);if(!$p)throw new RuntimeException('The selected product does not belong to your Seller Account.');$variationLabel='';if($vid){$q=$pdo->prepare('SELECT variation_label FROM marketplace_product_variations WHERE id=? AND product_id=?');$q->execute([$vid,$pid]);$variationLabel=(string)$q->fetchColumn();if($variationLabel==='')throw new RuntimeException('Invalid product variation.');}
$batch=trim((string)($_POST['batch_number']??''));if($batch===''||mb_strlen($batch)>100)throw new RuntimeException('Enter a valid Batch / Lot Number.');$q=$pdo->prepare('SELECT id FROM marketplace_inventory WHERE product_id=? AND (variation_id <=> ?) AND batch_number=? AND id<>?');$q->execute([$pid,$vid?:null,$batch,$iid]);if($q->fetchColumn())throw new RuntimeException('That Batch / Lot Number already exists for this product variation.');
$n=static fn($k)=>(float)str_replace(',','',(string)($_POST[$k]??0));$status=trim((string)($_POST['stock_status']??'Out of Stock'));if(!in_array($status,['Available','On Hand','Reserved','In Transit','Expired','Damaged','Quarantined','Out of Stock'],true))throw new RuntimeException('Choose a valid Stock Status.');$addQuantity=$iid?max(0,$n('add_quantity')):0;$stock=$iid?0:max(0,$n('quantity_to_add'));if(!$iid&&$stock<=0)throw new RuntimeException('Enter a Quantity to Add greater than zero.');if($iid){$existingStockStmt=$pdo->prepare('SELECT i.stock_on_hand,i.storage_location FROM marketplace_inventory i JOIN marketplace_products p ON p.id=i.product_id WHERE i.id=? AND p.seller_account_id=? AND i.product_id=?');$existingStockStmt->execute([$iid,$sid,$pid]);$existingStockRow=$existingStockStmt->fetch(PDO::FETCH_ASSOC);if(!$existingStockRow)throw new RuntimeException('The selected inventory batch could not be verified.');$stock=max(0,(float)$existingStockRow['stock_on_hand'])+$addQuantity;$loc=(string)($existingStockRow['storage_location']??'');}$sold=max(0,$n('sold'));if($sold>$stock)throw new RuntimeException('Sold quantity cannot exceed Stock on Hand.');$target=max(0,$n('target_stock_level'));$on=max(0,$n('on_order_stock'));$back=max(0,$n('backorders'));$avg=max(0,$n('average_daily_usage'));$max=max(0,$n('max_daily_usage'));$al=max(0,$n('average_lead_time'));$ml=max(0,$n('max_lead_time'));$safety=max(0,$max*$ml-$avg*$al);$rp=$avg*$al+$safety;$rq=max(0,$target-($stock+$on-$back));$reorder=$on>0?'On Order':($rp>0&&$stock<$rp*0.20?'Critical':($rp>0&&$stock<$rp?'Low Stock':($rp>0&&$stock>$rp*1.20?'Overstocked':'Sufficient')));$exp=trim((string)($_POST['expiration_date']??''));if($exp!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$exp))throw new RuntimeException('Enter a valid expiration date.');$retail=(float)$p['retail_price'];$selling=(float)$p['selling_price'];$loc=$iid?($loc??''):'';
if(!$iid){$q=$pdo->prepare("INSERT INTO marketplace_inventory(product_id,variation_id,sku,batch_number,added_quantity,supply_chain_type,stock_on_hand,sold,tax_rate,vat_rate,percentage_tax_rate,income_tax_rate,withholding_tax_rate,other_tax_rate,unit_price,retail_price,selling_price,stock_value,status,storage_location,reorder_point,reorder_quantity,average_daily_usage,max_daily_usage,average_lead_time,max_lead_time,safety_stock_level,target_stock_level,on_order_stock,backorders,expiration_date,stock_status,last_updated_details,latest_loaded) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())");$q->execute([$pid,$vid?:null,'INV-'.strtoupper(bin2hex(random_bytes(8))),$batch,$stock,trim((string)$p['supply_chain_entity'])?:'Manufacturer',$stock,0,0,0,0,0,0,0,$selling,$retail,$selling,round($stock*$selling,2),$reorder,$loc?:null,$rp,$rq,$avg,$max,$al,$ml,$safety,$target,$on,$back,$exp?:null,$status ,'Stock batch added by seller']);}
else{$q=$pdo->prepare('SELECT i.id FROM marketplace_inventory i JOIN marketplace_products p ON p.id=i.product_id WHERE i.id=? AND p.seller_account_id=? AND i.product_id=?');$q->execute([$iid,$sid,$pid]);if(!$q->fetchColumn())throw new RuntimeException('The selected inventory batch could not be verified.');$q=$pdo->prepare('UPDATE marketplace_inventory SET batch_number=?,stock_on_hand=?,sold=?,storage_location=?,reorder_point=?,reorder_quantity=?,average_daily_usage=?,max_daily_usage=?,average_lead_time=?,max_lead_time=?,safety_stock_level=?,target_stock_level=?,on_order_stock=?,backorders=?,expiration_date=?,stock_status=?,status=?,retail_price=?,unit_price=?,selling_price=?,stock_value=?,last_updated_details=?,latest_loaded=NOW() WHERE id=?');$q->execute([$batch,$stock,$sold,$loc?:null,$rp,$rq,$avg,$max,$al,$ml,$safety,$target,$on,$back,$exp?:null,$status,$reorder,$retail,$selling,$selling,round(max(0,$stock-$sold)*$retail,2),'Inventory batch updated by seller',$iid]);}
if(!$iid){$_SESSION['creator_inventory_saved']=['type'=>'add','product_name'=>(string)$p['product_name'],'product_id'=>(string)$p['product_code'],'variation'=>$variationLabel];}else{$_SESSION['creator_inventory_saved']=['type'=>'edit','product_name'=>(string)$p['product_name'],'product_id'=>(string)$p['product_code']];}header('Location: workspace.php?page=my-seller-page&seller_section=my-inventory');exit;
}catch(Throwable $error){$creatorSellerProductActionError=$error->getMessage();}}
$creatorInventorySaved=$_SESSION['creator_inventory_saved']??null;unset($_SESSION['creator_inventory_saved']);$creatorInventoryDeleted=(int)($_SESSION['creator_inventory_deleted_count']??0);unset($_SESSION['creator_inventory_deleted_count']);$creatorInventoryDeletedDetails=(array)($_SESSION['creator_inventory_deleted_details']??[]);unset($_SESSION['creator_inventory_deleted_details']);
$creatorMarketplaceCategories=$pdo->query("SELECT id,name,parent_id FROM marketplace_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$creatorMarketplaceProducts=[];
if ($creatorSellerAccount && $creatorSellerStatus==='Active') {
    $sellerProductsStmt=$pdo->prepare("SELECT p.*,c.name AS category_name,sc.name AS subcategory_name,
        (SELECT pp.photo_path FROM marketplace_product_photos pp WHERE pp.product_id=p.id ORDER BY pp.sort_order ASC,pp.id ASC LIMIT 1) AS primary_photo,
        (SELECT pv.photo_path FROM marketplace_product_variations pv WHERE pv.product_id=p.id AND COALESCE(pv.photo_path,'')<>'' ORDER BY pv.sort_order ASC,pv.id ASC LIMIT 1) AS variation_photo,
        (SELECT GROUP_CONCAT(NULLIF(pv.variation_label,'') ORDER BY pv.sort_order ASC,pv.id ASC SEPARATOR ', ') FROM marketplace_product_variations pv WHERE pv.product_id=p.id) AS variation_summary,
        (SELECT COALESCE(SUM(i.stock_on_hand-i.sold),0) FROM marketplace_inventory i WHERE i.product_id=p.id) AS available_stock,
        EXISTS(SELECT 1 FROM marketplace_inventory i WHERE i.product_id=p.id) AS has_inventory
        FROM marketplace_products p
        LEFT JOIN marketplace_categories c ON c.id=p.category_id
        LEFT JOIN marketplace_categories sc ON sc.id=p.subcategory_id
        WHERE p.seller_account_id=? ORDER BY p.id DESC");
    $sellerProductsStmt->execute([(int)$creatorSellerAccount['id']]);
    $creatorMarketplaceProducts=$sellerProductsStmt->fetchAll(PDO::FETCH_ASSOC);
}
$creatorSellerInventoryGroups=[];if($creatorSellerAccount&&$creatorSellerStatus==='Active'){$q=$pdo->prepare("SELECT p.id pid,p.product_name,p.product_code,p.barcode_value,p.brand,p.model,p.retail_price,p.selling_price,v.id vid,v.variation_label,i.id iid,i.batch_number,i.added_quantity,i.stock_on_hand,i.sold,i.safety_stock_level,i.on_order_stock,i.stock_status,i.status,i.storage_location,i.reorder_point,i.reorder_quantity,i.target_stock_level,i.backorders,i.average_daily_usage,i.max_daily_usage,i.average_lead_time,i.max_lead_time,i.expiration_date FROM marketplace_products p LEFT JOIN marketplace_product_variations v ON v.product_id=p.id LEFT JOIN marketplace_inventory i ON i.product_id=p.id AND ((v.id IS NOT NULL AND i.variation_id=v.id) OR (v.id IS NULL AND i.variation_id IS NULL)) WHERE p.seller_account_id=? ORDER BY p.product_name,v.sort_order,i.id DESC");$q->execute([(int)$creatorSellerAccount['id']]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$k=(int)$r['pid'].':'.(int)($r['vid']??0);if(!isset($creatorSellerInventoryGroups[$k])){$creatorSellerInventoryGroups[$k]=$r;$creatorSellerInventoryGroups[$k]['batches']=[];}if(!empty($r['iid']))$creatorSellerInventoryGroups[$k]['batches'][]=$r;}}$creatorSellerInventoryGroups=array_values($creatorSellerInventoryGroups);


$sellerInfoEditError=(string)($_SESSION['seller_info_edit_error']??'');unset($_SESSION['seller_info_edit_error']);
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='update_seller_account_information') {
    verify_csrf();
    try {
        if (!$creatorSellerAccount || (int)$creatorSellerAccount['user_id']!==(int)$user['id']) throw new RuntimeException('Seller account could not be verified.');
        $value=static fn(string $key):string=>trim((string)($_POST[$key]??''));
        $last=$value('registered_last_name');$first=$value('registered_first_name');$middle=$value('registered_middle_name');$suffix=$value('registered_suffix');
        $businessType=$value('business_type');$businessName=$value('business_name');$businessAddress=$value('business_address');$zip=$value('zip_code');
        $authority=$value('registration_authority');$email=strtolower($value('business_email'));$contact=$value('business_contact');$vat=$value('vat_status');
        $permitOther=$value('permit_other');$idOther=$value('government_id_other');$sworn=$value('sworn_declaration');
        $businessTypes=['Sole Proprietorship','Corporation/Cooperative/Partnership','Single Person Corporation'];
        $authorities=['Department of Trade and Industry (DTI)','Security and Exchange Commission (SEC)','Cooperative Development Authority'];
        $permitsAllowed=['Business Permit/Mayor\'s Permit','DHSUD License to Sell (LTS)','FDA License to Operate (LTO)','Sanitary Permit & Health Certificates','Fire Safety Inspection Certificate (FSIC)','Locational / Zoning Clearance','Barangay Clearance','BIR Certificate of Registration (COR / Form 2303)','Special / Ambulant / Bazaar Vendor Permits','Import Commodity Clearance (ICC)','Other Permits/Licenses'];
        $idsAllowed=['Philippine National ID','Philippine Passport','Driver’s License','PRC ID','Postal ID','Voter’s ID','SSS ID / UMID / MySSS Card','GSIS ID','PhilHealth ID','TIN ID','Pag-IBIG Loyalty Card Plus','Others'];
        $permits=array_values(array_intersect($permitsAllowed,array_map('strval',(array)($_POST['permits']??[]))));
        $ids=array_values(array_intersect($idsAllowed,array_map('strval',(array)($_POST['government_ids']??[]))));
        if($last===''||$first===''||!in_array($businessType,$businessTypes,true)||$businessName===''||$businessAddress===''||$zip===''||!in_array($authority,$authorities,true)||!filter_var($email,FILTER_VALIDATE_EMAIL)||$contact===''||!in_array($vat,['VAT Registered','Non-VAT Registered'],true)||!in_array($sworn,['Yes','No'],true)||!$permits||!$ids) throw new RuntimeException('Please complete all required seller information fields and select at least one permit/license and government-issued ID.');
        if(in_array('Other Permits/Licenses',$permits,true)&&$permitOther==='')throw new RuntimeException('Please specify the other permit/license.');
        if(in_array('Others',$ids,true)&&$idOther==='')throw new RuntimeException('Please specify the other government-issued ID.');
        if(!in_array('Other Permits/Licenses',$permits,true))$permitOther='';
        if(!in_array('Others',$ids,true))$idOther='';
        if(empty($_POST['terms_accepted']))throw new RuntimeException('Please accept the Terms and Conditions / Data Privacy.');
        $creatorName=trim((string)($user['full_name']??$user['nickname']??'Creator'));
        $creatorName=preg_replace('/[^A-Za-z0-9_-]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$creatorName)?:$creatorName);
        $creatorName=trim((string)$creatorName,'-_')?:'Creator';
        $relativeRoot='seller/'.(int)$user['id'].'-'.$creatorName;
        foreach(['registration_files','permit_files','id_files'] as $fileColumn){
            $existing=json_decode((string)($creatorSellerAccount[$fileColumn]??'[]'),true);
            if(is_array($existing))foreach($existing as $file){$path=(string)($file['path']??'');if(preg_match('#^seller/[^/]+/#',$path,$m)){$relativeRoot=rtrim(substr($m[0],0,-1),'/');break 2;}}
        }
        $uploadRoot=realpath(__DIR__.'/../public');
        if($uploadRoot===false)throw new RuntimeException('The public upload directory is unavailable.');
        $sellerRoot=$uploadRoot.'/'.$relativeRoot;
        if(!is_dir($sellerRoot)&&!mkdir($sellerRoot,0775,true)&&!is_dir($sellerRoot))throw new RuntimeException('The seller upload folder could not be created.');
        $fileSets=[];
        foreach(['registration_files'=>'Business Registration Certificate','permit_files'=>'Permits and Licenses','id_files'=>'Government Issued  ID'] as $field=>$folder){
            $list=json_decode((string)($creatorSellerAccount[$field]??'[]'),true);$list=is_array($list)?$list:[];
            foreach((array)($_POST['delete_files']??[]) as $deleteKey){
                if(!preg_match('/^'.preg_quote($field,'/').':(\d+)$/',(string)$deleteKey,$match))continue;
                $idx=(int)$match[1];if(!isset($list[$idx]))continue;
                $path=(string)($list[$idx]['path']??'');
                if(str_starts_with($path,$relativeRoot.'/')){
                    $full=$uploadRoot.'/'.ltrim($path,'/');
                    $real=realpath($full);
                    if($real!==false&&str_starts_with($real,$sellerRoot.DIRECTORY_SEPARATOR)&&is_file($real))@unlink($real);
                }
                unset($list[$idx]);
            }
            $list=array_values($list);
            $input=$_FILES[$field]??null;
            if(is_array($input)&&is_array($input['name']??null)){
                $target=$sellerRoot.'/'.$folder;$targetRel=$relativeRoot.'/'.$folder;
                if(!is_dir($target)&&!mkdir($target,0775,true)&&!is_dir($target))throw new RuntimeException('A seller document folder could not be created.');
                foreach($input['name'] as $i=>$original){
                    $err=(int)($input['error'][$i]??UPLOAD_ERR_NO_FILE);if($err===UPLOAD_ERR_NO_FILE)continue;
                    if($err!==UPLOAD_ERR_OK||(int)($input['size'][$i]??0)<1||(int)$input['size'][$i]>10*1024*1024)throw new RuntimeException('Each uploaded file must be valid and 10MB or smaller.');
                    $tmp=(string)($input['tmp_name'][$i]??'');if(!is_uploaded_file($tmp))throw new RuntimeException('An uploaded file could not be verified.');
                    $original=basename((string)$original);$base=pathinfo($original,PATHINFO_FILENAME);$ext=pathinfo($original,PATHINFO_EXTENSION);
                    $safe=preg_replace('/[^A-Za-z0-9_-]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$base)?:$base);$safe=trim((string)$safe,'-_')?:'document';
                    $filename=$safe.($ext!==''?'.'.preg_replace('/[^A-Za-z0-9]/','',$ext):'');$n=1;
                    while(file_exists($target.'/'.$filename)){$filename=$safe.'-'.$n.($ext!==''?'.'.preg_replace('/[^A-Za-z0-9]/','',$ext):'');$n++;}
                    if(!move_uploaded_file($tmp,$target.'/'.$filename))throw new RuntimeException('A file could not be saved to the seller folder.');
                    $list[]=['path'=>$targetRel.'/'.$filename,'name'=>$original];
                }
            }
            $fileSets[$field]=json_encode($list,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        }
        $swornPath=(string)($creatorSellerAccount['sworn_file_path']??'');
        if(!empty($_POST['delete_sworn_file'])&&$swornPath!==''){
            if(str_starts_with($swornPath,$relativeRoot.'/')){$real=realpath($uploadRoot.'/'.ltrim($swornPath,'/'));if($real!==false&&str_starts_with($real,$sellerRoot.DIRECTORY_SEPARATOR)&&is_file($real))@unlink($real);}
            $swornPath='';
        }
        if(isset($_FILES['sworn_file'])&&(int)($_FILES['sworn_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            $one=$_FILES['sworn_file'];if((int)$one['error']!==UPLOAD_ERR_OK||(int)$one['size']<1||(int)$one['size']>10*1024*1024||!is_uploaded_file((string)$one['tmp_name']))throw new RuntimeException('The Sworn Declaration file must be valid and 10MB or smaller.');
            $folder=$sellerRoot.'/Sworn Declaration';if(!is_dir($folder)&&!mkdir($folder,0775,true)&&!is_dir($folder))throw new RuntimeException('The Sworn Declaration folder could not be created.');
            $original=basename((string)$one['name']);$base=pathinfo($original,PATHINFO_FILENAME);$ext=pathinfo($original,PATHINFO_EXTENSION);$safe=preg_replace('/[^A-Za-z0-9_-]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$base)?:$base);$safe=trim((string)$safe,'-_')?:'sworn-declaration';
            $filename=$safe.($ext!==''?'.'.preg_replace('/[^A-Za-z0-9]/','',$ext):'');$n=1;while(file_exists($folder.'/'.$filename)){$filename=$safe.'-'.$n.($ext!==''?'.'.preg_replace('/[^A-Za-z0-9]/','',$ext):'');$n++;}
            if(!move_uploaded_file((string)$one['tmp_name'],$folder.'/'.$filename))throw new RuntimeException('The Sworn Declaration file could not be saved.');
            $swornPath=$relativeRoot.'/Sworn Declaration/'.$filename;
        }
        if($sworn==='No'&&$swornPath!==''){if(str_starts_with($swornPath,$relativeRoot.'/')){$real=realpath($uploadRoot.'/'.ltrim($swornPath,'/'));if($real!==false&&str_starts_with($real,$sellerRoot.DIRECTORY_SEPARATOR)&&is_file($real))@unlink($real);}$swornPath='';}
        if($sworn==='Yes'&&$swornPath==='')throw new RuntimeException('Upload a Sworn Declaration file when Yes is selected.');
        if(!$fileSets['registration_files']||$fileSets['registration_files']==='[]')throw new RuntimeException('At least one Business Registration Certificate file must remain attached.');
        $stmt=$pdo->prepare("UPDATE marketplace_seller_accounts SET registered_last_name=?,registered_first_name=?,registered_middle_name=?,registered_suffix=?,business_type=?,business_name=?,business_address=?,zip_code=?,registration_authority=?,registration_files=?,permits_json=?,permit_other=?,permit_files=?,government_ids_json=?,government_id_other=?,id_files=?,business_email=?,business_contact=?,vat_status=?,sworn_declaration=?,sworn_file_path=?,terms_accepted=1,updated_at=NOW() WHERE id=? AND user_id=?");
        $stmt->execute([$last,$first,$middle?:null,$suffix?:null,$businessType,$businessName,$businessAddress,$zip,$authority,$fileSets['registration_files'],json_encode($permits,JSON_UNESCAPED_UNICODE),$permitOther?:null,$fileSets['permit_files'],json_encode($ids,JSON_UNESCAPED_UNICODE),$idOther?:null,$fileSets['id_files'],$email,$contact,$vat,$sworn,$swornPath?:null,(int)$creatorSellerAccount['id'],(int)$user['id']]);
        header('Location: workspace.php?page=my-seller-page&seller_section=shop-information&seller_info_updated=1');exit;
    } catch(Throwable $error) {
        $_SESSION['seller_info_edit_error']=$error->getMessage();
        header('Location: workspace.php?page=my-seller-page&seller_section=shop-information');exit;
    }
}
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='request_seller_reactivation') {
    verify_csrf();
    if ($creatorSellerAccount && $creatorSellerStatus==='Inactive') {
        $reactivateStmt=$pdo->prepare("UPDATE marketplace_seller_accounts SET application_status='Pending Approval',submitted_at=NOW() WHERE id=? AND user_id=? AND application_status='Inactive'");
        $reactivateStmt->execute([(int)$creatorSellerAccount['id'],(int)$user['id']]);
        header('Location: workspace.php?page=dashboard&seller_reactivation_requested=1');
        exit;
    }
    header('Location: workspace.php?page=dashboard');
    exit;
}
$activePage=(string)($_GET['page']??'dashboard');
if (!in_array($activePage,['dashboard','my-profile','page-management','my-seller-page'],true)) { $activePage='dashboard'; }
if ($activePage==='my-seller-page' && (!$creatorSellerAccount || $creatorSellerStatus!=='Active')) { header('Location: workspace.php?page=dashboard'); exit; }
$pageSection=(string)($_GET['section']??'articles');
if (!in_array($pageSection,['articles','forums','photo-gallery','videos'],true)) { $pageSection='articles'; }
$sellerSection=(string)($_GET['seller_section']??'shop-information');
$sellerSections=[
    'shop-information'=>['group'=>'Shop Information','label'=>'Shop Information','description'=>'View the seller and business details submitted when you created your Seller Account.'],
    'my-orders'=>['group'=>'Orders','label'=>'My Orders','description'=>'Manage orders received by your shop.'],
    'return-refund-cancelled'=>['group'=>'Orders','label'=>'Return/Refund/Cancelled','description'=>'Review return, refund, and cancelled order requests.'],
    'shipping'=>['group'=>'Orders','label'=>'Shipping','description'=>'Manage order fulfillment and shipping activities.'],
    'my-products'=>['group'=>'Products','label'=>'My Products','description'=>'Manage the products listed by your shop.'],
    'my-inventory'=>['group'=>'Products','label'=>'My Inventory','description'=>'Manage stock levels, batches, locations, and reorder information for your products.'],
    'ads'=>['group'=>'Marketing','label'=>'Ads','description'=>'Manage promotional advertisements for your shop.'],
    'deals'=>['group'=>'Marketing','label'=>'Deals','description'=>'Create and manage shop deals.'],
    'discounts'=>['group'=>'Marketing','label'=>'Discounts','description'=>'Manage product and shop discounts.'],
    'vouchers'=>['group'=>'Marketing','label'=>'Vouchers','description'=>'Create and manage customer vouchers.'],
    'affiliates'=>['group'=>'Marketing','label'=>'Affiliates','description'=>'Manage affiliate promotions and partnerships.'],
    'my-income'=>['group'=>'Finance','label'=>'My Income','description'=>'Review income generated by your shop.'],
    'banks'=>['group'=>'Finance','label'=>'Banks','description'=>'Manage your shop payout bank information.'],
    'loans'=>['group'=>'Finance','label'=>'Loans','description'=>'View and manage available shop financing information.'],
    'balance'=>['group'=>'Finance','label'=>'Balance','description'=>'Review your current shop balance.'],
    'review'=>['group'=>'Customer Service','label'=>'Review','description'=>'View and respond to customer product and shop reviews.'],
    'chat'=>['group'=>'Customer Service','label'=>'Chat','description'=>'Communicate with your customers.'],
];
if (!isset($sellerSections[$sellerSection])) $sellerSection='shop-information';
$sellerMenuGroups=[
    'Orders'=>['my-orders','return-refund-cancelled','shipping'],
    'Products'=>['my-products','my-inventory'],
    'Marketing'=>['ads','deals','discounts','vouchers','affiliates'],
    'Finance'=>['my-income','banks','loans','balance'],
    'Customer Service'=>['review','chat'],
];
$search=trim((string)($_GET['q']??''));
$sql="SELECT c.id,c.title,c.status,c.updated_at,cat.name AS category_name,sub.name AS subcategory_name FROM content c JOIN categories cat ON cat.id=c.category_id LEFT JOIN categories sub ON sub.id=c.subcategory_id WHERE c.owner_id=?";
$params=[$user['id']];
if($search!==''){$sql.=" AND (c.title LIKE ? OR c.excerpt LIKE ?)";$like="%$search%";$params[]=$like;$params[]=$like;}
$sql.=" ORDER BY c.updated_at DESC";$stmt=$pdo->prepare($sql);$stmt->execute($params);$items=$stmt->fetchAll();
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Creator workspace</title><link rel="stylesheet" href="assets/css/site.css"></head><body>
<header class="creator-site-header"><div class="wrap nav"><a class="brand" href="../index.php">Z.C. commonplace<span>.</span></a><nav class="navlinks"><a href="../index.php?session_context=creator" target="_blank" rel="noopener noreferrer">View public site</a><a class="btn light" href="logout.php?scope=creator">Sign out</a></nav></div></header>
<nav class="creator-main-menu" aria-label="Creator navigation"><div class="wrap creator-main-menu-inner">
<a class="creator-main-menu-link<?= $activePage==="dashboard" ? " active" : "" ?>" href="workspace.php?page=dashboard"<?= $activePage==="dashboard" ? " aria-current=\"page\"" : "" ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.4" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.4" stroke="currentColor" stroke-width="1.7"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.4" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.4" stroke="currentColor" stroke-width="1.7"/></svg>Dashboard</a>
<a class="creator-main-menu-link<?= $activePage==="my-profile" ? " active" : "" ?>" href="workspace.php?page=my-profile"<?= $activePage==="my-profile" ? " aria-current=\"page\"" : "" ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="8" r="3.5" stroke="currentColor" stroke-width="1.7"/><path d="M4.8 20c.7-3.4 3.2-5.2 7.2-5.2s6.5 1.8 7.2 5.2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>My Profile</a>
<a class="creator-main-menu-link<?= $activePage==="page-management" ? " active" : "" ?>" href="workspace.php?page=page-management"<?= $activePage==="page-management" ? " aria-current=\"page\"" : "" ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21V5.5Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M4 6h16M8 10h8M8 13h6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>Page Management</a>
<?php if($creatorSellerAccount): ?>
<?php if($creatorSellerStatus==='Active'): ?>
<a class="creator-main-menu-link<?= $activePage==="my-seller-page" ? " active" : "" ?>" href="workspace.php?page=my-seller-page"<?= $activePage==="my-seller-page" ? " aria-current=\"page\"" : "" ?>><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3.5 9.5 12 4l8.5 5.5V20h-17V9.5Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 20v-6h6v6M7.5 10.5h.01M12 10.5h.01M16.5 10.5h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>My Seller Page</a>
<?php else: ?>
<span class="creator-main-menu-link creator-main-menu-link-disabled" aria-disabled="true" title="<?=e($creatorSellerStatus==='Inactive'?'Seller account inactive':($creatorSellerStatus==='Pending Approval'?'Seller account pending approval':'Seller account unavailable'))?>"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3.5 9.5 12 4l8.5 5.5V20h-17V9.5Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 20v-6h6v6M7.5 10.5h.01M12 10.5h.01M16.5 10.5h.01" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>My Seller Page</span>
<?php if($creatorSellerStatus==='Inactive'): ?><form method="post" class="creator-seller-reactivate-form"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="request_seller_reactivation"><button type="submit" class="btn creator-seller-reactivate-button">Reactivate Seller Account</button></form><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
</div></nav>
<main class="wrap dashboard creator-dashboard-layout"><section>
<?php if($activePage==="dashboard"): ?>
<div class="section-head"><div><div class="eyebrow">Creator dashboard</div><h2>Your creative space</h2><p class="muted">Create and manage your work. Submissions stay private until approved for publication.</p></div><a class="btn" href="content-edit.php">+ Create new</a></div>
<div class="stats"><div class="stat"><span class="muted">Your items</span><b><?=count($items)?></b></div><div class="stat"><span class="muted">Pending review</span><b><?=count(array_filter($items,fn($x)=>$x['status']==='pending_review'))?></b></div><div class="stat"><span class="muted">Published</span><b><?=count(array_filter($items,fn($x)=>$x['status']==='published'))?></b></div></div>
<?php endif; ?>
<?php if($activePage==="my-profile"): ?>
<section class="panel creator-profile-panel" id="my-profile">
<div class="creator-profile-heading"><div><div class="eyebrow">My Profile</div><h2>Creator Profile</h2><p class="muted">Your public identity, content presence, and business offerings.</p></div><span class="creator-profile-status"><?=e(ucfirst((string)($profile['account_status']??'approved')))?></span></div>

<div class="creator-profile-group creator-profile-card creator-profile-identity"><div class="creator-profile-group-heading"><h3>Identity and Visual Branding</h3><button type="button" class="btn light creator-profile-edit" data-profile-modal="identity">Edit</button></div>
<div class="creator-branding-preview">
<div class="creator-profile-banner"><?php if(!empty($profile['banner_path'])): ?><img src="<?=e((string)$profile['banner_path'])?>" alt="Creator banner"><?php else: ?><span>Banner not uploaded</span><?php endif; ?></div>
<div class="creator-profile-avatar"><?php if(!empty($profile['avatar_path'])): ?><img src="<?=e((string)$profile['avatar_path'])?>" alt="Creator avatar"><?php else: ?><span><?=e(strtoupper(substr((string)($profile['nickname']??$profile['full_name']??'C'),0,1)))?></span><?php endif; ?></div>
</div>
<div class="creator-profile-grid creator-identity-details">
<div><span class="muted">Full Name</span><strong><?=e((string)($profile['full_name']??'—'))?></strong></div>
<div><span class="muted">Nickname</span><strong><?=e((string)($profile['nickname']??'Not added yet'))?></strong></div>
<div><span class="muted">Email Address</span><strong><?=e((string)($profile['email']??'—'))?></strong><small><?=!empty($profile['email_verified_at'])?'Email verified':'Email not verified'?></small></div>
<div><span class="muted">Mobile Number</span><strong><?=e((string)($profile['mobile_no']??'Not added yet'))?></strong><small><?=!empty($profile['phone_verified_at'])?'Mobile verified':'Mobile not verified'?></small></div>
<div><span class="muted">Birthdate</span><strong><?=e($formatProfileDate(isset($profile['birthdate'])?(string)$profile['birthdate']:null))?></strong></div>
<div><span class="muted">Birthplace</span><strong><?=e((string)($profile['birthplace']??'Not added yet'))?></strong></div>
<div class="creator-identity-bio"><span class="muted">Short Bio / Credential Notes</span><strong class="creator-profile-notes"><?=e($identityBio!==''?$identityBio:'Not added yet')?></strong></div>
<div><span class="muted">Account Created</span><strong><?=e($formatProfileDate(isset($profile['created_at'])?(string)$profile['created_at']:null,'F j, Y g:i A'))?></strong></div>
<div><span class="muted">Last Updated</span><strong><?=e($formatProfileDate(isset($profile['updated_at'])?(string)$profile['updated_at']:null,'F j, Y g:i A'))?></strong></div>
</div></div>

<div class="creator-profile-group creator-profile-card creator-profile-social"><div class="creator-profile-group-heading"><h3>Content &amp; Social Hub</h3><button type="button" class="btn light creator-profile-edit" data-profile-modal="social">Edit</button></div>
<div class="creator-profile-subheading">Social Hub</div>
<div class="creator-social-grid">
<?php foreach(['Facebook'=>'facebook_url','X'=>'x_url','YouTube'=>'youtube_url'] as $network=>$field): ?>
<div class="creator-profile-tile"><span><?=e($network)?></span><?php if(!empty($profile[$field]) && preg_match('~^https?://~i',(string)$profile[$field])): ?><a href="<?=e((string)$profile[$field])?>" target="_blank" rel="noopener noreferrer"><?=e((string)$profile[$field])?></a><?php else: ?><small>Not connected</small><?php endif; ?></div>
<?php endforeach; ?>
<div class="creator-profile-tile"><span>Other Social Media</span><strong><?=!empty($profile['other_social_links'])?nl2br(e((string)$profile['other_social_links'])):'Not added yet'?></strong></div>
</div>
<div class="creator-profile-subheading creator-profile-subheading-spaced">Posts &amp; Articles</div>
<div class="panel creator-posts-panel"><table class="table"><thead><tr><th>Post / Article</th><th>Category</th><th>Published</th><th>Status</th></tr></thead><tbody>
<?php foreach($publishedPosts as $post): ?><tr><td><?=e((string)$post['title'])?></td><td><?=e((string)$post['category_name'])?></td><td><?=e($formatProfileDate(isset($post['published_at'])?(string)$post['published_at']:null))?></td><td><span class="status">Published</span></td></tr><?php endforeach; ?>
<?php if(!$publishedPosts): ?><tr><td colspan="4">No published posts or articles yet.</td></tr><?php endif; ?>
</tbody></table></div>
</div>

<div class="creator-profile-group creator-profile-card creator-profile-business"><div class="creator-profile-group-heading"><h3>Monetization &amp; Business Offerings</h3><button type="button" class="btn light creator-profile-edit" data-profile-modal="business">Edit</button></div>
<div class="creator-social-grid creator-business-grid">
<div class="creator-profile-tile"><span>Affiliate Links</span><strong><?=!empty($profile['affiliate_links'])?nl2br(e((string)$profile['affiliate_links'])):'Not added yet'?></strong></div>
<div class="creator-profile-tile"><span>Direct Support</span><?php if(!empty($profile['direct_support_url']) && preg_match('~^https?://~i',(string)$profile['direct_support_url'])): ?><a href="<?=e((string)$profile['direct_support_url'])?>" target="_blank" rel="noopener noreferrer"><?=e((string)$profile['direct_support_url'])?></a><?php else: ?><small>Not configured</small><?php endif; ?></div>
<div class="creator-profile-tile"><span>E-Commerce</span><?php if(!empty($profile['ecommerce_url']) && preg_match('~^https?://~i',(string)$profile['ecommerce_url'])): ?><a href="<?=e((string)$profile['ecommerce_url'])?>" target="_blank" rel="noopener noreferrer"><?=e((string)$profile['ecommerce_url'])?></a><?php else: ?><small>Not configured</small><?php endif; ?></div>
</div>
</div>

</section>
<?php if(!empty($_SESSION['creator_profile_success'])): $profileSuccess=$_SESSION['creator_profile_success']; unset($_SESSION['creator_profile_success']); ?><div class="creator-profile-modal is-open" id="creator-profile-flash-modal" role="dialog" aria-modal="true"><div class="creator-profile-modal-dialog"><div class="creator-profile-success-content"><span class="creator-profile-success-icon" aria-hidden="true">✓</span><h3><?=e(implode(' ',$profileSuccess['messages']??[]))?></h3><button type="button" class="btn" id="creator-profile-flash-ok">OK</button></div></div></div><script>document.getElementById('creator-profile-flash-ok').addEventListener('click',function(){window.location.href=<?=json_encode(!empty($profileSuccess['requires_relogin'])?'login.php':'workspace.php?page=my-profile')?>});</script><?php endif; ?><?php if(!empty($_GET['profile_saved'])): ?><div class="creator-profile-save-notice" role="status">Profile section successfully updated.</div><?php endif; ?>
<?php if(!empty($_GET['identity_updated'])): ?><div class="creator-profile-modal is-open" id="creator-profile-success-modal" role="dialog" aria-modal="true" aria-label="Profile updated"><div class="creator-profile-modal-dialog"><div class="creator-profile-success-content"><span class="creator-profile-success-icon" aria-hidden="true">✓</span><h3>Your profile has been successfully updated.</h3><button type="button" class="btn" id="creator-profile-success-ok">OK</button></div></div></div><script>document.getElementById('creator-profile-success-ok').addEventListener('click',function(){window.location.replace('workspace.php?page=my-profile');});</script><?php endif; ?>
<div class="creator-profile-modal" id="profile-modal-identity" aria-hidden="true"><div class="creator-profile-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="profile-identity-title"><div class="creator-profile-modal-head"><h3 id="profile-identity-title">Edit Identity and Visual Branding</h3><button type="button" class="creator-profile-modal-close" aria-label="Close">&times;</button></div><form method="post" action="<?=e((string)($_SERVER['SCRIPT_NAME']??'workspace.php'))?>" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_creator_profile_section"><input type="hidden" name="profile_section" value="identity"><div class="creator-name-fields"><label>Lastname<input name="last_name" maxlength="100" required value="<?=e((string)($profile['last_name']??''))?>"></label><label>Firstname<input name="first_name" maxlength="100" required value="<?=e((string)($profile['first_name']??''))?>"></label><label>Middle Name<input name="middle_name" maxlength="100" value="<?=e((string)($profile['middle_name']??''))?>"></label><label>Suffix<input name="name_suffix" maxlength="30" placeholder="Jr., Sr., III" value="<?=e((string)($profile['name_suffix']??''))?>"></label><label>Nickname<input name="nickname" maxlength="80" value="<?=e((string)($profile['nickname']??''))?>"></label></div><label>Short Bio / Credential Notes<textarea name="credential_notes" maxlength="500" rows="4"><?=e($identityBio)?></textarea><small>Maximum 500 characters.</small></label><div class="creator-image-editor" data-image-editor="avatar" data-existing-src="<?=e((string)($profile['avatar_path']??''))?>"><label>Avatar Photo<input type="file" name="avatar" accept="image/jpeg,image/jpg,image/png,image/avif,image/webp"><small>JPEG, JPG, PNG, AVIF, or WebP; maximum 10 MB.</small></label><div class="creator-image-preview-wrap"><span class="creator-image-preview-label">Avatar crop preview</span><div class="creator-image-preview avatar-crop-preview"><img alt="Avatar crop preview"></div><div class="creator-image-controls"><label>Zoom<input type="range" min="1" max="3" step=".01" value="1" data-crop-control="zoom"></label><label>Horizontal position<input type="range" min="0" max="100" value="50" data-crop-control="x"></label><label>Vertical position<input type="range" min="0" max="100" value="50" data-crop-control="y"></label></div></div></div><div class="creator-image-editor" data-image-editor="banner" data-existing-src="<?=e((string)($profile['banner_path']??''))?>"><label>Banner Image<input type="file" name="banner" accept="image/jpeg,image/jpg,image/png,image/avif,image/webp"><small>JPEG, JPG, PNG, AVIF, or WebP; maximum 10 MB.</small></label><div class="creator-image-preview-wrap"><span class="creator-image-preview-label">Banner crop preview</span><div class="creator-image-preview banner-crop-preview"><img alt="Banner crop preview"></div><div class="creator-image-controls"><label>Zoom<input type="range" min="1" max="3" step=".01" value="1" data-crop-control="zoom"></label><label>Horizontal position<input type="range" min="0" max="100" value="50" data-crop-control="x"></label><label>Vertical position<input type="range" min="0" max="100" value="50" data-crop-control="y"></label></div></div></div><div class="creator-name-fields creator-personal-fields"><label>Email Address<input type="email" name="email" maxlength="190" required value="<?=e((string)($profile['email']??''))?>"></label><label>Mobile Number<input type="tel" name="mobile_no" maxlength="20" value="<?=e((string)($profile['mobile_no']??''))?>" placeholder="+63 9XX XXX XXXX"></label><label>Birthdate<input type="date" name="birthdate" max="<?=e(date('Y-m-d'))?>" value="<?=e((string)($profile['birthdate']??''))?>"></label><label>Birthplace<input name="birthplace" maxlength="180" value="<?=e((string)($profile['birthplace']??''))?>"></label></div><div class="creator-password-section"><h4>Change Password</h4><p class="muted">Leave both password fields blank to keep your current password.</p><label>New Password<input type="password" name="new_password" id="creator-new-password" minlength="10" autocomplete="new-password"></label><label>Retype New Password<input type="password" name="confirm_password" id="creator-confirm-password" minlength="10" autocomplete="new-password"></label><div class="creator-password-strength"><div class="creator-password-strength-track"><span id="creator-password-strength-bar"></span></div><small id="creator-password-strength-label">Password strength: Not entered</small></div><ul class="creator-password-requirements"><li data-rule="length">At least 10 characters</li><li data-rule="upper">At least 1 uppercase letter</li><li data-rule="lower">At least 1 lowercase letter</li><li data-rule="number">At least 1 number</li><li data-rule="symbol">At least 1 symbol</li><li data-rule="match">Passwords match</li></ul></div><div class="creator-profile-modal-actions"><button class="btn" type="submit">Save Changes</button></div></form></div></div>
<div class="creator-profile-modal" id="profile-modal-social" aria-hidden="true"><div class="creator-profile-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="profile-social-title"><div class="creator-profile-modal-head"><h3 id="profile-social-title">Edit Content &amp; Social Hub</h3><button type="button" class="creator-profile-modal-close" aria-label="Close">&times;</button></div><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_creator_profile_section"><input type="hidden" name="profile_section" value="social"><label>Facebook URL<input type="url" name="facebook_url" placeholder="https://facebook.com/..." value="<?=e((string)($profile['facebook_url']??''))?>"></label><label>X URL<input type="url" name="x_url" placeholder="https://x.com/..." value="<?=e((string)($profile['x_url']??''))?>"></label><label>YouTube URL<input type="url" name="youtube_url" placeholder="https://youtube.com/..." value="<?=e((string)($profile['youtube_url']??''))?>"></label><label>Other Social Media<textarea name="other_social_links" rows="4" placeholder="Add other social links, one per line"><?=e((string)($profile['other_social_links']??''))?></textarea></label><div class="creator-profile-modal-actions"><button type="button" class="btn light creator-profile-modal-close">Cancel</button><button class="btn" type="submit">Save Changes</button></div></form></div></div>
<div class="creator-profile-modal" id="profile-modal-business" aria-hidden="true"><div class="creator-profile-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="profile-business-title"><div class="creator-profile-modal-head"><h3 id="profile-business-title">Edit Monetization &amp; Business Offerings</h3><button type="button" class="creator-profile-modal-close" aria-label="Close">&times;</button></div><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_creator_profile_section"><input type="hidden" name="profile_section" value="business"><label>Affiliate Links<textarea name="affiliate_links" rows="4" placeholder="Add affiliate links, one per line"><?=e((string)($profile['affiliate_links']??''))?></textarea></label><label>Direct Support URL<input type="url" name="direct_support_url" placeholder="https://..." value="<?=e((string)($profile['direct_support_url']??''))?>"></label><label>E-Commerce URL<input type="url" name="ecommerce_url" placeholder="https://..." value="<?=e((string)($profile['ecommerce_url']??''))?>"></label><div class="creator-profile-modal-actions"><button type="button" class="btn light creator-profile-modal-close">Cancel</button><button class="btn" type="submit">Save Changes</button></div></form></div></div>
<script>
const creatorNewPassword=document.getElementById('creator-new-password');
const creatorConfirmPassword=document.getElementById('creator-confirm-password');
function updateCreatorPasswordStrength(){
 if(!creatorNewPassword)return;
 const value=creatorNewPassword.value;
 const checks={length:value.length>=10,upper:/[A-Z]/.test(value),lower:/[a-z]/.test(value),number:/[0-9]/.test(value),symbol:/[^A-Za-z0-9]/.test(value),match:value.length>0&&value===creatorConfirmPassword.value};
 Object.entries(checks).forEach(([rule,valid])=>{const item=document.querySelector('.creator-password-requirements [data-rule="'+rule+'"]');if(item)item.classList.toggle('is-valid',valid);});
 const score=Object.values(checks).filter(Boolean).length,bar=document.getElementById('creator-password-strength-bar'),label=document.getElementById('creator-password-strength-label');
 if(bar){bar.style.width=(score/6*100)+'%';bar.style.background=score>=6?'#4caf78':score>=4?'#d2a34b':'#b63c55';}
 if(label)label.textContent='Password strength: '+(value===''?'Not entered':score<=2?'Weak':score<=4?'Fair':score===5?'Good':'Strong');
}
[creatorNewPassword,creatorConfirmPassword].forEach(input=>input?.addEventListener('input',updateCreatorPasswordStrength));
document.querySelectorAll('.creator-profile-modal form').forEach(form=>form.addEventListener('submit',event=>{
 if(form.querySelector('[name="profile_section"]')?.value!=='identity')return;
 const password=creatorNewPassword?.value||'',confirmation=creatorConfirmPassword?.value||'';
 if((password!==''||confirmation!=='')&&!(password.length>=10&&/[A-Z]/.test(password)&&/[a-z]/.test(password)&&/[0-9]/.test(password)&&/[^A-Za-z0-9]/.test(password)&&password===confirmation)){event.preventDefault();updateCreatorPasswordStrength();alert('Password must be at least 10 characters and include uppercase, lowercase, number, and symbol characters. Retype the same password to confirm.');}
}));
const creatorImageEditors=[...document.querySelectorAll('.creator-image-editor')];
creatorImageEditors.forEach(editor=>{
 const input=editor.querySelector('input[type=file]'),preview=editor.querySelector('.creator-image-preview'),image=preview.querySelector('img');
 const controls={zoom:editor.querySelector('[data-crop-control="zoom"]'),x:editor.querySelector('[data-crop-control="x"]'),y:editor.querySelector('[data-crop-control="y"]')};
 let sourceImage=null,sourceUrl=null,drag=null;
 function renderCrop(){
  if(!sourceImage)return;
  const zoom=Number(controls.zoom.value),x=Number(controls.x.value)/100,y=Number(controls.y.value)/100,box=preview.getBoundingClientRect(),width=Math.max(1,box.width),height=Math.max(1,box.height);
  const scale=Math.max(width/sourceImage.naturalWidth,height/sourceImage.naturalHeight)*zoom,drawWidth=sourceImage.naturalWidth*scale,drawHeight=sourceImage.naturalHeight*scale;
  image.style.width=drawWidth+'px';image.style.height=drawHeight+'px';image.style.left=((width-drawWidth)*x)+'px';image.style.top=((height-drawHeight)*y)+'px';
 }
 function showExistingImage(){
  const existingUrl=editor.dataset.existingSrc||'';
  if(!existingUrl){preview.classList.remove('has-image');image.removeAttribute('src');sourceImage=null;return;}
  const existingImage=new Image();
  existingImage.onload=()=>{sourceImage=existingImage;image.src=existingUrl;preview.classList.add('has-image');controls.zoom.value='1';controls.x.value='50';controls.y.value='50';renderCrop();};
  existingImage.onerror=()=>{preview.classList.remove('has-image');image.removeAttribute('src');sourceImage=null;};
  existingImage.src=existingUrl;
 }
 function resetEditor(){
  drag=null;preview.classList.remove('has-image','is-dragging');image.removeAttribute('src');image.style.cssText='';
  controls.zoom.value='1';controls.x.value='50';controls.y.value='50';input.value='';
  sourceImage=null;if(sourceUrl){URL.revokeObjectURL(sourceUrl);sourceUrl=null;}
  showExistingImage();
 }
 preview.classList.add('creator-image-preview-draggable');preview.setAttribute('title','Drag the image to adjust its position');
 preview.addEventListener('pointerdown',event=>{
  if(!sourceImage||event.button!==0)return;
  const box=preview.getBoundingClientRect(),imgBox=image.getBoundingClientRect();
  drag={pointerId:event.pointerId,startX:event.clientX,startY:event.clientY,startLeft:imgBox.left-box.left,startTop:imgBox.top-box.top,overflowX:Math.max(0,imgBox.width-box.width),overflowY:Math.max(0,imgBox.height-box.height),boxWidth:box.width,boxHeight:box.height};
  try{preview.setPointerCapture(event.pointerId);}catch(error){}
  preview.classList.add('is-dragging');event.preventDefault();
 });
 preview.addEventListener('pointermove',event=>{
  if(!drag||event.pointerId!==drag.pointerId)return;
  const left=Math.max(-drag.overflowX,Math.min(0,drag.startLeft+(event.clientX-drag.startX)));
  const top=Math.max(-drag.overflowY,Math.min(0,drag.startTop+(event.clientY-drag.startY)));
  controls.x.value=String(Math.round((drag.overflowX?left/-drag.overflowX:0.5)*100));
  controls.y.value=String(Math.round((drag.overflowY?top/-drag.overflowY:0.5)*100));
  renderCrop();
 });
 function endCropDrag(event){if(!drag||event.pointerId!==drag.pointerId)return;drag=null;preview.classList.remove('is-dragging');}
 preview.addEventListener('pointerup',endCropDrag);preview.addEventListener('pointercancel',endCropDrag);preview.addEventListener('lostpointercapture',endCropDrag);
 input.addEventListener('change',()=>{
  const file=input.files&&input.files[0];if(!file)return;
  if(!/^image\/(jpeg|png|avif|webp)$/.test(file.type)||file.size>10*1024*1024){input.value='';alert('Choose a JPEG, JPG, PNG, AVIF, or WebP image that is 10 MB or smaller.');return;}
  if(sourceUrl)URL.revokeObjectURL(sourceUrl);sourceUrl=URL.createObjectURL(file);sourceImage=new Image();
  sourceImage.onload=()=>{
   image.src=sourceUrl;
   preview.classList.add('has-image');
   controls.zoom.value='1';controls.x.value='50';controls.y.value='50';
   renderCrop();
  };
  sourceImage.onerror=()=>{resetEditor();alert('The selected image could not be loaded.');};
  sourceImage.src=sourceUrl;
 });
 Object.values(controls).forEach(control=>control.addEventListener('input',renderCrop));
 window.addEventListener('resize',renderCrop);
 showExistingImage();
 editor._getCrop=()=>{const box=preview.getBoundingClientRect();return sourceImage&&input.files&&input.files.length?{image:sourceImage,zoom:Number(controls.zoom.value),x:Number(controls.x.value)/100,y:Number(controls.y.value)/100,input,previewWidth:box.width,previewHeight:box.height}:null;};
 editor._resetCrop=resetEditor;
});
const identityForm=document.querySelector('#profile-modal-identity form');
if(identityForm)identityForm.addEventListener('submit',async event=>{
 if(identityForm.dataset.cropReady==='1')return;
 const crops=creatorImageEditors.map(editor=>editor._getCrop()).filter(Boolean);if(!crops.length)return;event.preventDefault();
 const submit=identityForm.querySelector('button[type="submit"]');if(submit){submit.disabled=true;submit.textContent='Preparing photos…';}
 try{for(const crop of crops){const avatar=crop.input.name==='avatar',targetWidth=avatar?640:1600,targetHeight=avatar?640:Math.max(1,Math.round(1600*crop.previewHeight/crop.previewWidth)),scale=Math.max(targetWidth/crop.image.naturalWidth,targetHeight/crop.image.naturalHeight)*crop.zoom,drawWidth=crop.image.naturalWidth*scale,drawHeight=crop.image.naturalHeight*scale,canvas=document.createElement('canvas');canvas.width=targetWidth;canvas.height=targetHeight;canvas.getContext('2d').drawImage(crop.image,(targetWidth-drawWidth)*crop.x,(targetHeight-drawHeight)*crop.y,drawWidth,drawHeight);const blob=await new Promise((resolve,reject)=>canvas.toBlob(result=>result?resolve(result):reject(new Error('Image processing failed.')),'image/jpeg',.92)),file=new File([blob],(crop.input.files[0]?.name||crop.input.name).replace(/\.[^.]+$/,'')+'_cropped.jpg',{type:'image/jpeg'}),transfer=new DataTransfer();transfer.items.add(file);crop.input.files=transfer.files;}identityForm.dataset.cropReady='1';identityForm.requestSubmit();}
 catch(error){if(submit){submit.disabled=false;submit.textContent='Save Changes';}alert('Unable to prepare the selected photos. Please try again.');}
});
const identityUploadForm=document.querySelector('#profile-modal-identity form');
if(identityUploadForm)identityUploadForm.addEventListener('submit',event=>{
 if(identityUploadForm.dataset.cropReady!=='1' && [...identityUploadForm.querySelectorAll('input[type=file]')].some(input=>input.files.length))return;
 event.preventDefault();
 const formData=new FormData(identityUploadForm),hasPhoto=[...identityUploadForm.querySelectorAll('input[type=file]')].some(input=>input.files.length>0);
 let overlay=document.getElementById('creator-profile-upload-progress');
 if(!overlay){overlay=document.createElement('div');overlay.id='creator-profile-upload-progress';overlay.className='creator-profile-modal is-open';overlay.setAttribute('role','dialog');overlay.setAttribute('aria-modal','true');overlay.innerHTML='<div class="creator-profile-modal-dialog creator-upload-progress-dialog"><h3>'+(hasPhoto?'Uploading photos and saving your profile':'Saving your profile')+'</h3><p class="muted">'+(hasPhoto?'Please wait while your photos are uploaded and your profile changes are saved.':'Please wait while your profile changes are saved.')+'</p><div class="creator-upload-progress-track"><span></span></div><strong class="creator-upload-progress-value">0%</strong></div>';document.body.appendChild(overlay);}
 overlay.classList.add('is-open');overlay.setAttribute('aria-hidden','false');
 const bar=overlay.querySelector('.creator-upload-progress-track span'),value=overlay.querySelector('.creator-upload-progress-value');
 const xhr=new XMLHttpRequest();const uploadEndpoint=identityUploadForm.getAttribute('action')||window.location.pathname;xhr.open('POST',uploadEndpoint,true);xhr.setRequestHeader('X-Requested-With','XMLHttpRequest');
 let displayedProgress=0,progressTarget=0,progressTimer=null;
 const setProgress=percent=>{const safe=Math.max(0,Math.min(99,percent));displayedProgress=Math.max(displayedProgress,safe);bar.style.width=displayedProgress.toFixed(1)+'%';value.textContent=Math.floor(displayedProgress)+'%';};
 const stopProgress=()=>{if(progressTimer!==null){clearInterval(progressTimer);progressTimer=null;}};
 // Smooth the display so the upload feels like a real transfer instead of jumping
 // straight to completion. The percentage never reaches 100 until the server confirms.
 progressTimer=setInterval(()=>{
  if(progressTarget<90)progressTarget=Math.min(90,progressTarget+(hasPhoto?1.5:2));
  if(displayedProgress<progressTarget)setProgress(Math.min(progressTarget,displayedProgress+(hasPhoto?1.5:2)));
 },250);
 xhr.upload.addEventListener('progress',e=>{if(e.lengthComputable)progressTarget=Math.max(progressTarget,Math.min(88,(e.loaded/e.total)*88));});
 xhr.addEventListener('load',()=>{
  stopProgress();
  if(xhr.status<200||xhr.status>=300){overlay.remove();alert(xhr.responseText||'Unable to save your profile. Please try again.');return;}
  let result;try{result=JSON.parse(xhr.responseText);}catch(error){overlay.remove();alert('The server returned an unexpected response. Please refresh and check your profile.');return;}
  if(!result.success){overlay.remove();alert(result.message||'Unable to save your profile.');return;}
  setProgress(100);
  const messages=Array.isArray(result.messages)?result.messages:[];
  window.setTimeout(()=>{
   overlay.querySelector('.creator-upload-progress-dialog').innerHTML='<div class="creator-profile-success-content"><span class="creator-profile-success-icon" aria-hidden="true">✓</span><h3>'+messages.map(message=>String(message).replace(/[&<>"]/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[char]))).join('<br>')+'</h3><button type="button" class="btn" id="creator-profile-result-ok">OK</button></div>';
   document.getElementById('creator-profile-result-ok').addEventListener('click',()=>{if(result.requires_email_verification && result.email_verification_sent){window.location.href='logout.php?scope=creator&destination=verify-email&email='+encodeURIComponent(result.email||'');}else if(result.requires_relogin){window.location.href='logout.php?scope=creator&destination=signin';}else{window.location.href='workspace.php?page=my-profile';}});
  },350);
 });
 xhr.addEventListener('error',()=>{stopProgress();overlay.remove();alert('A network error occurred while saving your profile. Please try again.');});
 xhr.addEventListener('abort',()=>{stopProgress();overlay.remove();alert('The profile update was cancelled.');});
 xhr.send(formData);
});
function resetCreatorIdentityForm(){
 const form=document.querySelector('#profile-modal-identity form');if(!form)return;
 form.reset();creatorImageEditors.forEach(editor=>editor._resetCrop&&editor._resetCrop());
 delete form.dataset.cropReady;
 const submit=form.querySelector('button[type="submit"]');if(submit){submit.disabled=false;submit.textContent='Save Changes';}
 if(typeof updateCreatorPasswordStrength==='function')updateCreatorPasswordStrength();
}
document.querySelectorAll('[data-profile-modal]').forEach(button=>button.addEventListener('click',()=>{const modal=document.getElementById('profile-modal-'+button.dataset.profileModal);if(modal){if(modal.id==='profile-modal-identity')resetCreatorIdentityForm();modal.classList.add('is-open');modal.setAttribute('aria-hidden','false');document.body.classList.add('profile-modal-open');const first=modal.querySelector('input:not([type=hidden]),textarea');if(first)first.focus();}}));
function closeCreatorProfileModal(modal){if(!modal)return;if(modal.id==='profile-modal-identity')resetCreatorIdentityForm();modal.querySelectorAll('form').forEach(form=>{if(form.id!=='')return;form.reset();});modal.classList.remove('is-open');modal.setAttribute('aria-hidden','true');if(!document.querySelector('.creator-profile-modal.is-open'))document.body.classList.remove('profile-modal-open');}
document.querySelectorAll('.creator-profile-modal-close').forEach(button=>button.addEventListener('click',()=>closeCreatorProfileModal(button.closest('.creator-profile-modal'))));
document.addEventListener('keydown',event=>{if(event.key==='Escape'){document.querySelectorAll('.creator-profile-modal.is-open').forEach(closeCreatorProfileModal);}});
</script>
<?php endif; ?>
<?php if($activePage==="my-seller-page" && $creatorSellerAccount && $creatorSellerStatus==='Active'): ?>
<?php
$sellerJsonList=static function($value): array { $decoded=json_decode((string)$value,true); return is_array($decoded)?$decoded:[]; };
$sellerFileLinks=static function($value): string {
    $files=json_decode((string)$value,true);
    if(!is_array($files)||!$files)return '<span class="creator-seller-muted-value">No files uploaded</span>';
    $links=[];
    foreach($files as $file){
        if(!is_array($file))continue;
        $path=trim((string)($file['path']??''));
        if($path==='')continue;
        $name=trim((string)($file['name']??basename($path)))?:basename($path);
        $links[]='<a href="'.e(ltrim($path,'/')).'" target="_blank" rel="noopener noreferrer">'.e($name).'</a>';
    }
    return $links?'<div class="creator-seller-file-list">'.implode('',$links).'</div>':'<span class="creator-seller-muted-value">No files uploaded</span>';
};
$sellerDisplay=static function($value): string { $value=trim((string)($value??'')); return $value!==''?e($value):'<span class="creator-seller-muted-value">Not provided</span>'; };
$sellerPermits=$sellerJsonList($creatorSellerAccount['permits_json']??'[]');
$sellerGovernmentIds=$sellerJsonList($creatorSellerAccount['government_ids_json']??'[]');
$sellerRegisteredName=trim(implode(' ',array_filter([(string)($creatorSellerAccount['registered_first_name']??''),(string)($creatorSellerAccount['registered_middle_name']??''),(string)($creatorSellerAccount['registered_last_name']??''),(string)($creatorSellerAccount['registered_suffix']??'')],static fn($part)=>trim($part)!=='')));
?>
<style>
.marketplace-inventory-date-wrap{display:flex;align-items:center;gap:6px;position:relative;min-width:0}.marketplace-inventory-date-wrap>input[type="text"]{flex:1;min-width:0}.marketplace-inventory-date-trigger{width:38px;min-width:38px;height:38px;border:1px solid rgba(255,255,255,.18);border-radius:8px;background:rgba(255,255,255,.07);color:inherit;cursor:pointer}.marketplace-inventory-date-wrap>input[type="date"]{position:absolute!important;right:0!important;bottom:0!important;width:1px!important;height:1px!important;opacity:0!important;pointer-events:none!important;}

.creator-seller-products-heading-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
/* Match Add Product and Delete Selected to the rectangular Shop Information Edit My Info button. */
#creator-seller-add-product-open,#creator-seller-products-delete-selected{border:1px solid rgba(226,174,111,.45);border-radius:8px!important;background:linear-gradient(135deg,#9f263d,#68182d);color:#fff;padding:10px 16px;font:800 11px Ubuntu,sans-serif;box-shadow:none;}
#creator-seller-add-product-open:hover,#creator-seller-products-delete-selected:not(:disabled):hover{background:linear-gradient(135deg,#b32d49,#7b1d35);}
#creator-seller-products-delete-selected:disabled{opacity:.48;cursor:not-allowed;}
.creator-seller-product-alert{margin:10px 0;padding:10px 13px;border:1px solid rgba(214,77,102,.35);border-radius:9px;background:rgba(126,29,51,.16);color:#f2b7c5;font:12px Ubuntu,sans-serif}
.creator-seller-delete-confirm-overlay,.creator-seller-delete-success-overlay{position:fixed;inset:0;z-index:10080;display:flex;align-items:center;justify-content:center;padding:22px;background:rgba(7,3,6,.82);backdrop-filter:blur(6px)}
.creator-seller-delete-confirm-overlay[hidden],.creator-seller-delete-success-overlay[hidden]{display:none!important}
.creator-seller-delete-modal,.creator-seller-delete-success-modal{box-sizing:border-box;width:min(100%,650px);max-height:min(86vh,820px);overflow:auto;padding:28px 30px;border:1px solid rgba(191,89,112,.48);border-radius:16px;background:#170f14;color:#f5e9ed;box-shadow:0 24px 80px rgba(0,0,0,.62);font-family:Ubuntu,sans-serif}
.creator-seller-delete-notice-icon{width:58px;height:58px;margin:0 auto 12px;border:2px solid #e34b62;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#e34b62;font:400 52px/1 Ubuntu,sans-serif}
.creator-seller-delete-modal h3{text-align:center;font-size:25px;line-height:1.3;margin:0 0 20px}
.creator-seller-delete-success-modal h3{margin:0 0 16px;color:#fff0f3;font:800 19px/1.35 Ubuntu,sans-serif}
.creator-seller-delete-modal>p,.creator-seller-delete-success-modal>p{margin:0 0 16px;color:#f0e4e8;font:400 13px/1.6 Ubuntu,sans-serif}
.creator-seller-delete-preview-list{display:flex;flex-direction:column;gap:12px;margin:14px 0 22px;padding:0}
.creator-seller-delete-preview-item{display:flex;gap:8px;padding:11px 12px;border:1px solid rgba(202,160,73,.22);border-radius:8px;background:rgba(255,255,255,.035)}
.creator-seller-delete-preview-item>div{min-width:0;flex:1}
.creator-seller-delete-preview-number{color:#f0c84b;font-weight:800}
.creator-seller-delete-preview-line{margin:3px 0;color:#e9dce1;font:400 12px/1.5 Ubuntu,sans-serif;overflow-wrap:anywhere}
.creator-seller-delete-highlight{color:#f0c84b!important;font-weight:800!important}
.creator-seller-delete-modal .creator-seller-product-modal-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:20px}
.creator-seller-delete-modal .creator-seller-product-modal-actions button{border-radius:7px!important}
.creator-seller-delete-success-modal .marketplace-category-delete-success-ok{display:inline-flex;align-items:center;justify-content:center;min-width:80px;height:46px;margin-top:14px;padding:0 22px;border:0;border-radius:7px;background:#c52f43;color:#fff;font:700 13px Ubuntu,sans-serif;text-decoration:none}
.creator-seller-delete-success-modal .marketplace-category-delete-success-ok:hover{background:#dc4055}
@media(max-width:560px){.creator-seller-delete-modal,.creator-seller-delete-success-modal{padding:22px 18px}.creator-seller-delete-modal h3,.creator-seller-delete-success-modal h3{font-size:17px}}

.creator-seller-product-alert.success{border-color:rgba(70,170,112,.35);background:rgba(35,134,79,.13);color:#a8e6c0}
.creator-seller-products-bulkbar{display:flex;justify-content:flex-end;align-items:center;gap:12px;margin:16px 0 12px}
.creator-seller-select-all{display:flex;align-items:center;gap:7px;color:#f0c4cf;font:600 11px Ubuntu,sans-serif;cursor:pointer}
.creator-seller-select-all input,.creator-seller-product-select-cell input{appearance:none;width:19px;height:19px;border:1.5px solid #a72d48;border-radius:5px;background:linear-gradient(145deg,#35131f,#1b1016);cursor:pointer;display:inline-grid;place-content:center;vertical-align:middle}
.creator-seller-select-all input:checked,.creator-seller-product-select-cell input:checked{background:linear-gradient(135deg,#8f243b,#c43d57);border-color:#ed8498;box-shadow:0 0 0 2px rgba(190,52,75,.14)}
.creator-seller-select-all input:checked:after,.creator-seller-product-select-cell input:checked:after{content:"✓";font:700 13px Ubuntu,sans-serif;color:white}
.creator-seller-select-all input:indeterminate,.creator-seller-product-select-cell input:indeterminate{background:#a72d48}
.creator-seller-product-select-cell{text-align:center;width:36px}
.creator-seller-products-table tr.is-selected{background:rgba(139,31,48,.12)}
.creator-seller-products-table{width:100%;min-width:0;table-layout:fixed;border-collapse:collapse;color:#f2e8ec;font:11px Ubuntu,sans-serif}
.creator-seller-products-table th,.creator-seller-products-table td{box-sizing:border-box;overflow-wrap:anywhere;word-break:normal}
.creator-seller-products-table th:first-child,.creator-seller-products-table td:first-child{width:4%}
.creator-seller-products-table th:nth-child(2),.creator-seller-products-table td:nth-child(2){width:10%}
.creator-seller-products-table th:nth-child(3),.creator-seller-products-table td:nth-child(3){width:10%}
.creator-seller-products-table th:nth-child(4),.creator-seller-products-table td:nth-child(4){width:16%}
.creator-seller-products-table th:nth-child(5),.creator-seller-products-table td:nth-child(5){width:6%}
.creator-seller-products-table th:nth-child(6),.creator-seller-products-table td:nth-child(6){width:9%}
.creator-seller-products-table th:nth-child(7),.creator-seller-products-table td:nth-child(7){width:22%}
.creator-seller-products-table th:nth-child(8),.creator-seller-products-table td:nth-child(8){width:9%}
.creator-seller-products-table th:nth-child(9),.creator-seller-products-table td:nth-child(9){width:7%}
.creator-seller-products-table th:nth-child(10),.creator-seller-products-table td:nth-child(10){width:7%}
.creator-seller-products-table .marketplace-barcode-sticker{max-width:100%;padding:3px;background:#fff;border-radius:3px}
.creator-seller-products-table .marketplace-generated-barcode{width:100%;height:30px}
.creator-seller-products-table .marketplace-generated-barcode{display:block;min-width:105px;max-width:100%;background:#fff;padding:2px;box-sizing:border-box}
.creator-seller-products-table .marketplace-barcode-render-error{display:block;color:#222;background:#fff;padding:4px;font-size:10px;overflow-wrap:anywhere}
.creator-seller-product-code small{font-size:8px}
.creator-seller-products-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:13px;color:#bdaeb4;font:11px Ubuntu,sans-serif}
.creator-seller-products-pagination>div{display:flex;align-items:center;gap:5px;flex-wrap:wrap}
.creator-seller-products-pagination button{padding:7px 11px;border:1px solid rgba(208,139,158,.25);border-radius:7px;background:#21171d;color:#f0c4cf;font:10px Ubuntu,sans-serif;cursor:pointer}
.creator-seller-products-pagination button:disabled{opacity:.4;cursor:not-allowed}
.creator-seller-products-pagination button.is-active{background:linear-gradient(135deg,#8f243b,#bd344b);border-color:#d45a70;color:white}
.creator-seller-products-pagination button:focus-visible,.creator-seller-select-all input:focus-visible,.creator-seller-product-select-cell input:focus-visible{outline:2px solid #e17a8d;outline-offset:2px}
.creator-seller-product-modal-overlay{position:fixed;inset:0;z-index:10000;display:grid;place-items:center;padding:20px;background:rgba(7,4,7,.78);backdrop-filter:blur(7px)}
.creator-seller-product-modal-overlay[hidden]{display:none!important}
.creator-seller-product-modal{width:min(800px,95vw);max-height:88vh;overflow:auto;padding:22px;border:1px solid rgba(208,139,158,.3);border-radius:15px;background:linear-gradient(145deg,#2b1c24,#171116);box-shadow:0 25px 80px rgba(0,0,0,.55);color:#f5e9ed;font:12px Ubuntu,sans-serif}
.creator-seller-product-modal-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}
.creator-seller-product-modal-head h3{margin:4px 0;font-size:20px}
.creator-seller-add-form{display:grid;gap:13px}
.creator-seller-add-form label{display:grid;gap:6px;color:#e4cbd3;font:600 11px Ubuntu,sans-serif}
.creator-seller-add-form input,.creator-seller-add-form select,.creator-seller-add-form textarea{box-sizing:border-box;width:100%;min-height:36px;padding:8px 10px;border:1px solid rgba(208,139,158,.25);border-radius:8px;background:#171115;color:#f5e9ed;font:12px Ubuntu,sans-serif}
.creator-seller-product-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.creator-seller-product-modal-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:7px}
/* Add Product modal actions use the same rectangular treatment as Shop Information > Edit My Info. */
#creator-seller-add-product-cancel,#creator-seller-add-product-submit{border:1px solid rgba(226,174,111,.45);border-radius:8px!important;background:linear-gradient(135deg,#9f263d,#68182d);color:#fff;padding:10px 16px;font:800 11px Ubuntu,sans-serif;box-shadow:none;}
#creator-seller-add-product-cancel{background:transparent!important;color:#f2dce2;border-color:rgba(226,174,111,.55);}
#creator-seller-add-product-cancel:hover{background:rgba(255,255,255,.06)!important;border-color:rgba(226,174,111,.8);}
#creator-seller-add-product-submit:not(:disabled):hover{background:linear-gradient(135deg,#b32d49,#7b1d35);}
#creator-seller-add-product-submit:disabled{opacity:.55;cursor:not-allowed;}
.creator-seller-delete-modal{width:min(440px,94vw)}
.creator-product-error-modal{border:1px solid rgba(255,75,91,.7);background:linear-gradient(145deg,#32151d,#1b1015);box-shadow:0 0 0 1px rgba(255,75,91,.12),0 25px 80px rgba(0,0,0,.65)}.creator-product-error-modal h3{margin:8px 0;color:#ff6675;text-align:center;font-size:18px;font-weight:800}.creator-product-error-modal p{color:#f0d7dc;text-align:center;line-height:1.65}.creator-product-error-icon{display:grid;place-items:center;width:48px;height:48px;margin:0 auto 8px;border:2px solid #ff5365;border-radius:50%;background:rgba(255,65,85,.12);color:#ff6675;font-size:30px;font-weight:900;line-height:1}.creator-product-error-modal .creator-seller-product-modal-actions{justify-content:center}.creator-product-error-modal .creator-seller-product-modal-actions .btn{min-width:90px;background:linear-gradient(135deg,#a91f38,#d93450);border:1px solid #f05a70;color:#fff}
.creator-seller-delete-modal h3{margin-top:0}
.creator-seller-delete-modal p{color:#cdbdc4;line-height:1.6}
.creator-seller-no-products{padding:22px 10px}
@media(max-width:700px){.creator-seller-products-controls,.creator-seller-products-pagination{align-items:flex-start;flex-direction:column}.creator-seller-products-heading-actions{justify-content:flex-end}.creator-seller-product-form-grid{grid-template-columns:1fr}}
@media(max-width:560px){.creator-seller-products-table{min-width:880px}.creator-seller-products-table-wrap{overflow-x:auto}}
.creator-seller-products-heading{display:flex;align-items:center;justify-content:space-between;gap:12px}
.creator-seller-products-count{color:#d7b5c0;font:600 11px Ubuntu,sans-serif;border:1px solid rgba(208,139,158,.25);background:rgba(125,45,67,.12);padding:7px 11px;border-radius:999px;white-space:nowrap}
.creator-seller-products-panel{min-width:0;padding:16px;border:1px solid rgba(232,190,200,.16);border-radius:13px;background:linear-gradient(145deg,rgba(38,25,32,.92),rgba(19,15,19,.96));box-shadow:0 14px 35px rgba(0,0,0,.2)}
.creator-seller-products-controls{display:flex;justify-content:space-between;align-items:end;gap:12px;margin-bottom:14px;color:#d9cbd0;font:11px Ubuntu,sans-serif}
.creator-seller-products-controls label{display:flex;align-items:center;gap:8px}
.creator-seller-products-controls label:first-child{flex:1;max-width:360px}
.creator-seller-products-controls input,.creator-seller-products-controls select{box-sizing:border-box;min-height:36px;padding:7px 10px;border:1px solid rgba(208,139,158,.24);border-radius:8px;background:#171115;color:#f5e9ed;font:12px Ubuntu,sans-serif}
.creator-seller-products-controls input{width:100%;min-width:180px}
.creator-seller-products-controls select{width:76px}
.creator-seller-products-table-wrap{width:100%;overflow-x:auto}
.creator-seller-products-table{width:100%;min-width:880px;border-collapse:collapse;table-layout:fixed;color:#f2e8ec;font:11px Ubuntu,sans-serif}
.creator-seller-products-table th{padding:10px 8px;text-align:left;color:#f0c4cf;background:rgba(125,45,67,.2);border-bottom:1px solid rgba(208,139,158,.25);font-size:10px}
.creator-seller-products-table td{padding:10px 8px;vertical-align:middle;border-bottom:1px solid rgba(232,190,200,.1);overflow-wrap:anywhere}
.creator-seller-products-table th:nth-child(1){width:11%}.creator-seller-products-table th:nth-child(2){width:11%}.creator-seller-products-table th:nth-child(3){width:17%}.creator-seller-products-table th:nth-child(4){width:6%}.creator-seller-products-table th:nth-child(5){width:9%}.creator-seller-products-table th:nth-child(6){width:21%}.creator-seller-products-table th:nth-child(7){width:9%}.creator-seller-products-table th:nth-child(8){width:8%}.creator-seller-products-table th:nth-child(9){width:8%}
.creator-seller-products-table td small{display:block;margin-top:4px;color:#bdaeb4;font-size:9px;line-height:1.45}
.creator-seller-product-name{display:flex;align-items:center;gap:8px}.creator-seller-product-name img{width:44px;height:44px;flex:0 0 44px;object-fit:cover;border-radius:7px;border:1px solid rgba(255,255,255,.12)}
.creator-seller-product-taxes small{margin:0 0 2px}
.creator-seller-product-status{display:inline-flex;padding:5px 8px;border-radius:999px;font-size:9px;font-weight:700;background:rgba(35,134,79,.18);color:#a8e6c0;border:1px solid rgba(35,134,79,.35)}
.creator-seller-product-status.status-draft{background:rgba(181,154,36,.15);color:#f0d88a;border-color:rgba(181,154,36,.35)}
.creator-seller-product-status.status-discontinued{background:rgba(145,145,145,.15);color:#d0c8cc;border-color:rgba(145,145,145,.3)}
.creator-seller-product-actions{display:flex;align-items:center;justify-content:center;gap:4px;flex-wrap:wrap}.creator-seller-product-edit{padding:5px 8px;border:1px solid rgba(208,139,158,.38);border-radius:7px;background:linear-gradient(135deg,#8f243b,#bd344b);color:#fff;font:600 9px Ubuntu,sans-serif;cursor:pointer}.creator-seller-product-edit:hover{filter:brightness(1.12)}.creator-seller-product-view{position:relative}.creator-seller-product-view summary{list-style:none;cursor:pointer;display:inline-flex;justify-content:center;min-width:48px;padding:7px 12px;border:1px solid rgba(208,139,158,.38);border-radius:999px;background:rgba(125,45,67,.16);color:#f0c4cf;font:600 10px Ubuntu,sans-serif}.creator-seller-product-view summary::-webkit-details-marker{display:none}
.creator-seller-product-view>div{position:absolute;right:0;top:calc(100% + 7px);z-index:12;width:min(300px,75vw);padding:13px;border:1px solid rgba(208,139,158,.28);border-radius:10px;background:#21171d;box-shadow:0 12px 28px rgba(0,0,0,.45)}.creator-seller-product-view p{margin:7px 0;color:#d5c7cd;font-size:10px;line-height:1.5}
.creator-seller-products-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:13px;color:#bdaeb4;font:11px Ubuntu,sans-serif}
.creator-seller-products-pagination>div{display:flex;align-items:center;gap:5px}.creator-seller-products-pagination button{padding:7px 10px;border:1px solid rgba(208,139,158,.25);border-radius:7px;background:#21171d;color:#f0c4cf;font:10px Ubuntu,sans-serif;cursor:pointer}.creator-seller-products-pagination button:disabled{opacity:.4;cursor:not-allowed}.creator-seller-products-pagination #creator-seller-products-page-numbers{display:flex;gap:4px}.creator-seller-products-pagination #creator-seller-products-page-numbers button.is-active{background:linear-gradient(135deg,#8f243b,#bd344b);border-color:#d45a70;color:white}
.creator-seller-products-table tr[hidden]{display:none!important}
@media(max-width:680px){.creator-seller-products-controls,.creator-seller-products-pagination{align-items:stretch;flex-direction:column}.creator-seller-products-controls label:first-child{max-width:none}.creator-seller-products-pagination>div{justify-content:flex-start;flex-wrap:wrap}.creator-seller-products-heading{align-items:flex-start}}

/* Stack the variation image above the product identity details in each record. */
.creator-seller-products-table .creator-seller-product-name{display:flex;flex-direction:column;align-items:flex-start;justify-content:center;gap:7px;text-align:left}
.creator-seller-products-table .creator-seller-product-variation-photo{display:block;width:76px;height:76px;max-width:100%;flex:0 0 auto;object-fit:contain;object-position:center;border:1px solid rgba(255,255,255,.14);border-radius:7px;background:#fff}
.creator-seller-products-table .creator-seller-product-name-details{display:flex;flex-direction:column;align-items:flex-start;gap:3px;min-width:0;width:100%}
.creator-seller-products-table .creator-seller-product-name-details strong{display:block;line-height:1.4}
.creator-seller-products-table .creator-seller-product-name-details small{display:block;margin:0;line-height:1.35}
/* Keep every seller product record cell directly aligned with its matching column header. */
.creator-seller-products-table{width:100%;min-width:1180px;table-layout:fixed;border-collapse:collapse}
.creator-seller-products-table th,
.creator-seller-products-table td{box-sizing:border-box;vertical-align:middle;overflow-wrap:anywhere}
.creator-seller-products-table th:nth-child(1),.creator-seller-products-table td:nth-child(1){width:4%;text-align:center}
.creator-seller-products-table th:nth-child(2),.creator-seller-products-table td:nth-child(2){width:10%}
.creator-seller-products-table th:nth-child(3),.creator-seller-products-table td:nth-child(3){width:10%}
.creator-seller-products-table th:nth-child(4),.creator-seller-products-table td:nth-child(4){width:16%}
.creator-seller-products-table th:nth-child(5),.creator-seller-products-table td:nth-child(5){width:6%;text-align:center}
.creator-seller-products-table th:nth-child(6),.creator-seller-products-table td:nth-child(6){width:9%;text-align:right}
.creator-seller-products-table th:nth-child(7),.creator-seller-products-table td:nth-child(7){width:22%;text-align:left}
.creator-seller-products-table th:nth-child(8),.creator-seller-products-table td:nth-child(8){width:9%;text-align:right}
.creator-seller-products-table th:nth-child(9),.creator-seller-products-table td:nth-child(9){width:7%;text-align:center}
.creator-seller-products-table th:nth-child(10),.creator-seller-products-table td:nth-child(10){width:7%;text-align:center}
.creator-seller-products-table th{white-space:normal;line-height:1.35}
.creator-seller-products-table td{white-space:normal}
.creator-seller-products-table-wrap{width:100%;max-width:100%;overflow-x:auto}
.creator-seller-product-select-cell{width:auto;text-align:center}
.creator-seller-products-table .creator-seller-product-code,
.creator-seller-products-table .creator-seller-product-name{text-align:left}
@media(max-width:560px){.creator-seller-products-table{min-width:1180px}}

/* Mirror the Administrator > Products > Master Catalog table geometry and cell spacing. */
.creator-seller-products-table{
 width:100%!important;min-width:1180px!important;max-width:100%!important;
 table-layout:fixed!important;border-collapse:collapse!important
}
.creator-seller-products-table th,
.creator-seller-products-table td{
 box-sizing:border-box!important;min-width:0!important;
 padding:11px 10px!important;white-space:normal!important;
 overflow-wrap:anywhere!important;word-break:normal!important;
 text-align:left;vertical-align:top
}
.creator-seller-products-table th{
 color:#cbbdc2;font-size:10px;text-transform:uppercase;letter-spacing:.06em;
 line-height:1.35
}
.creator-seller-products-table th:nth-child(1),
.creator-seller-products-table td:nth-child(1){width:3%!important;padding-left:3px!important;padding-right:3px!important;text-align:center!important}
.creator-seller-products-table th:nth-child(2),
.creator-seller-products-table td:nth-child(2){width:13%!important}
.creator-seller-products-table th:nth-child(3),
.creator-seller-products-table td:nth-child(3){width:12%!important}
.creator-seller-products-table th:nth-child(4),
.creator-seller-products-table td:nth-child(4){width:14%!important}
.creator-seller-products-table th:nth-child(5),
.creator-seller-products-table td:nth-child(5){width:6%!important}
.creator-seller-products-table th:nth-child(6),
.creator-seller-products-table td:nth-child(6){width:10%!important}
.creator-seller-products-table th:nth-child(7),
.creator-seller-products-table td:nth-child(7){width:18%!important}
.creator-seller-products-table th:nth-child(8),
.creator-seller-products-table td:nth-child(8){width:10%!important}
.creator-seller-products-table th:nth-child(9),
.creator-seller-products-table td:nth-child(9){width:7%!important}
.creator-seller-products-table th:nth-child(10),
.creator-seller-products-table td:nth-child(10){width:12%!important}
.creator-seller-products-table td strong{font-size:12px}
.creator-seller-products-table td small{display:block;white-space:normal;line-height:1.45;margin-top:3px}
.creator-seller-products-table .creator-seller-product-name{
 display:flex;flex-direction:column;align-items:flex-start;justify-content:center;
 gap:7px;text-align:left
}
.creator-seller-products-table .creator-seller-product-variation-photo{
 display:block;width:76px;height:76px;max-width:100%;flex:0 0 auto;
 object-fit:contain;object-position:center
}
.creator-seller-products-table .creator-seller-product-name-details{
 display:flex;flex-direction:column;align-items:flex-start;gap:3px;min-width:0;width:100%
}
.creator-seller-products-table .creator-seller-product-name-details small{margin:0;line-height:1.35}
.creator-seller-products-table .creator-seller-product-taxes{text-align:left!important}
.creator-seller-products-table .creator-seller-product-select-cell{width:auto;text-align:center!important}
.creator-seller-products-table .creator-seller-product-status{white-space:normal}
.creator-seller-products-table .marketplace-actions{display:flex;align-items:center;gap:6px;min-width:0;flex-wrap:wrap}
.creator-seller-products-table .creator-seller-product-view summary{list-style:none;cursor:pointer}
.creator-seller-products-table .creator-seller-product-view>div{min-width:240px;max-width:min(320px,80vw);white-space:normal}

/* Precisely center the multiplication-sign glyph inside the delete notice circle. */
.creator-seller-delete-notice-icon{
  display:grid!important;
  place-items:center!important;
  box-sizing:border-box!important;
  padding:0!important;
  font-family:Arial,sans-serif!important;
  font-size:42px!important;
  font-weight:400!important;
  line-height:1!important;
  text-align:center!important;
}
.creator-seller-delete-notice-icon::first-letter{line-height:1!important}


/* Delete success dialog: centered confirmation, checkmark, and 600px modal width. */
.creator-seller-delete-success-modal{
  width:min(100%,600px)!important;
  max-width:600px!important;
  display:flex!important;
  flex-direction:column!important;
  align-items:center!important;
  text-align:center!important;
  box-sizing:border-box!important;
}
.creator-seller-delete-success-icon{
  width:64px!important;height:64px!important;min-width:64px!important;
  margin:0 auto 16px!important;padding:0!important;box-sizing:border-box!important;
  display:grid!important;place-items:center!important;
  border:2px solid #63d49b!important;border-radius:50%!important;
  color:#79e3ad!important;font:400 42px/1 Arial,sans-serif!important;
}
.creator-seller-delete-success-modal h3{
  width:100%!important;text-align:center!important;
  margin:0 0 16px!important;font-size:21px!important;
}
.creator-seller-delete-success-modal>p{
  width:100%!important;text-align:center!important;
}
.creator-seller-delete-success-modal>.marketplace-category-delete-success-ok{
  align-self:center!important;margin:18px auto 0!important;
}
.creator-seller-delete-success-modal .creator-seller-delete-preview-list{
  width:100%!important;text-align:left!important;box-sizing:border-box!important;
}

</style>
<section class="creator-seller-workspace" id="my-seller-page">
 <div class="creator-seller-workspace-heading"><div><div class="eyebrow">Seller workspace</div><h2>My Seller Page</h2><p class="muted">Manage your shop, orders, products, marketing, finances, and customer service.</p></div></div>
 <div class="creator-seller-workspace-layout">
  <aside class="creator-seller-sidebar" aria-label="My Seller Page menu">
   <a class="creator-seller-menu-link<?=$sellerSection==='shop-information'?' active':''?>" href="workspace.php?page=my-seller-page&amp;seller_section=shop-information"<?=$sellerSection==='shop-information'?' aria-current="page"':''?>><span class="creator-seller-menu-icon">⌂</span>Shop Information</a>
   <?php foreach($sellerMenuGroups as $groupName=>$sectionKeys): $groupOpen=in_array($sellerSection,$sectionKeys,true); $groupId='seller-menu-'.strtolower(str_replace(' ','-',$groupName)); ?>
   <div class="creator-seller-menu-group<?=$groupOpen?' is-open':''?>">
    <div class="creator-seller-menu-heading"><span><?=$groupName==='Customer Service'?'♡':($groupName==='Marketing'?'✦':($groupName==='Finance'?'₱':($groupName==='Products'?'▣':'▤')))?></span><?=e($groupName)?></div>
    <div class="creator-seller-submenu" id="<?=e($groupId)?>">
     <?php foreach($sectionKeys as $sectionKey): $sectionInfo=$sellerSections[$sectionKey]; ?>
     <a class="creator-seller-submenu-link<?=$sellerSection===$sectionKey?' active':''?>" href="workspace.php?page=my-seller-page&amp;seller_section=<?=e($sectionKey)?>"<?=$sellerSection===$sectionKey?' aria-current="page"':''?>><?=e($sectionInfo['label'])?></a>
     <?php endforeach; ?>
    </div>
   </div>
   <?php endforeach; ?>
  </aside>
  <div class="creator-seller-workspace-content">
   <?php if($sellerSection==='shop-information'): ?>
   <div class="creator-seller-content-heading creator-seller-info-heading"><div><div class="eyebrow">Shop Information</div><h3>Seller Account Information</h3></div><button type="button" class="creator-seller-edit-button" data-open-seller-info-edit>Edit My Info</button></div>
   <div class="creator-seller-information-card">
    <div class="creator-seller-information-grid">
     <div><span>Registered Complete Name</span><strong><?=$sellerDisplay($sellerRegisteredName)?></strong></div>
     <div><span>Business Type</span><strong><?=$sellerDisplay($creatorSellerAccount['business_type']??'')?></strong></div>
     <div><span>Business Name / Trade Name</span><strong><?=$sellerDisplay($creatorSellerAccount['business_name']??'')?></strong></div>
     <div class="wide"><span>Business Complete Address</span><strong><?=$sellerDisplay($creatorSellerAccount['business_address']??'')?></strong></div>
     <div><span>Zip Code</span><strong><?=$sellerDisplay($creatorSellerAccount['zip_code']??'')?></strong></div>
     <div><span>Business Email Address</span><strong><?=$sellerDisplay($creatorSellerAccount['business_email']??'')?></strong></div>
     <div><span>Business Contact Number</span><strong><?=$sellerDisplay($creatorSellerAccount['business_contact']??'')?></strong></div>
     <div><span>VAT Registration Status</span><strong><?=$sellerDisplay($creatorSellerAccount['vat_status']??'')?></strong></div>
     <div><span>Seller Account Status</span><strong class="creator-seller-active-status"><?=$sellerDisplay($creatorSellerAccount['application_status']??'')?></strong></div>
    </div>
    <h4>Business Registration Certificate</h4>
    <div class="creator-seller-information-grid">
     <div><span>Issuing Agency</span><strong><?=$sellerDisplay($creatorSellerAccount['registration_authority']??'')?></strong></div>
     <div class="wide"><span>Uploaded Registration Certificate</span><?=$sellerFileLinks($creatorSellerAccount['registration_files']??'[]')?></div>
    </div>
    <h4>Permits and Licenses</h4>
    <div class="creator-seller-information-grid">
     <div class="wide"><span>Selected Permits / Licenses</span><strong><?=$sellerDisplay(implode(', ',$sellerPermits))?></strong></div>
     <div><span>Other Permit / License</span><strong><?=$sellerDisplay($creatorSellerAccount['permit_other']??'')?></strong></div>
     <div class="wide"><span>Uploaded Permits / Licenses</span><?=$sellerFileLinks($creatorSellerAccount['permit_files']??'[]')?></div>
    </div>
    <h4>Government-Issued IDs</h4>
    <div class="creator-seller-information-grid">
     <div><span>Selected Government IDs</span><strong><?=$sellerDisplay(implode(', ',$sellerGovernmentIds))?></strong></div>
     <div><span>Other Government ID</span><strong><?=$sellerDisplay($creatorSellerAccount['government_id_other']??'')?></strong></div>
     <div class="wide"><span>Uploaded Government IDs</span><?=$sellerFileLinks($creatorSellerAccount['id_files']??'[]')?></div>
    </div>
    <h4>Sworn Declaration and Submission</h4>
    <div class="creator-seller-information-grid">
     <div><span>Sworn Declaration</span><strong><?=$sellerDisplay($creatorSellerAccount['sworn_declaration']??'No')?></strong></div>
     <div><span>Terms and Conditions / Data Privacy</span><strong><?=!empty($creatorSellerAccount['terms_accepted'])?'Accepted':'Not accepted'?></strong></div>
     <div class="wide"><span>Sworn Declaration Document</span><?php if(!empty($creatorSellerAccount['sworn_file_path'])): ?><div class="creator-seller-file-list"><a href="<?=e(ltrim((string)$creatorSellerAccount['sworn_file_path'],'/'))?>" target="_blank" rel="noopener noreferrer"><?=e(basename((string)$creatorSellerAccount['sworn_file_path']))?></a></div><?php else: ?><strong class="creator-seller-muted-value">No file uploaded</strong><?php endif; ?></div>
     <div><span>Date Submitted</span><strong><?=$sellerDisplay($formatProfileDate(isset($creatorSellerAccount['submitted_at'])?(string)$creatorSellerAccount['submitted_at']:null,'F j, Y g:i A'))?></strong></div>
     <div><span>Account Created</span><strong><?=$sellerDisplay($formatProfileDate(isset($creatorSellerAccount['created_at'])?(string)$creatorSellerAccount['created_at']:null,'F j, Y g:i A'))?></strong></div>
     <div><span>Last Updated</span><strong><?=$sellerDisplay($formatProfileDate(isset($creatorSellerAccount['updated_at'])?(string)$creatorSellerAccount['updated_at']:null,'F j, Y g:i A'))?></strong></div>
    </div>
   </div>
   <div class="creator-seller-edit-modal" id="creator-seller-edit-modal" aria-hidden="true">
    <div class="creator-seller-edit-dialog" role="dialog" aria-modal="true" aria-labelledby="creator-seller-edit-title">
     <div class="creator-seller-edit-modal-head"><div><div class="eyebrow">Shop Information</div><h3 id="creator-seller-edit-title">Edit Seller Account Information</h3></div></div>
     <?php if($sellerInfoEditError!==''): ?><div class="creator-seller-edit-error"><?=e($sellerInfoEditError)?></div><?php endif; ?>
     <form method="post" enctype="multipart/form-data" class="creator-seller-edit-form">
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_seller_account_information">
      <h4>Registered Seller</h4><div class="creator-seller-edit-grid">
       <label>Lastname *<input name="registered_last_name" required value="<?=e((string)($creatorSellerAccount['registered_last_name']??''))?>"></label>
       <label>Firstname *<input name="registered_first_name" required value="<?=e((string)($creatorSellerAccount['registered_first_name']??''))?>"></label>
       <label>Middlename<input name="registered_middle_name" value="<?=e((string)($creatorSellerAccount['registered_middle_name']??''))?>"></label>
       <label>Suffix<input name="registered_suffix" value="<?=e((string)($creatorSellerAccount['registered_suffix']??''))?>"></label>
      </div>
      <h4>Business Information</h4><div class="creator-seller-edit-grid">
       <label>Business Type *<select name="business_type" required><?php foreach(['Sole Proprietorship','Corporation/Cooperative/Partnership','Single Person Corporation'] as $v): ?><option value="<?=e($v)?>"<?=($creatorSellerAccount['business_type']??'')===$v?' selected':''?>><?=e($v)?></option><?php endforeach; ?></select></label>
       <label>Business Name / Trade Name *<input name="business_name" required value="<?=e((string)($creatorSellerAccount['business_name']??''))?>"></label>
       <label class="wide">Business Complete Address *<textarea name="business_address" required rows="2"><?=e((string)($creatorSellerAccount['business_address']??''))?></textarea></label>
       <label>Zip Code *<input name="zip_code" required value="<?=e((string)($creatorSellerAccount['zip_code']??''))?>"></label>
       <label>Business Email Address *<input type="email" name="business_email" required value="<?=e((string)($creatorSellerAccount['business_email']??''))?>"></label>
       <label>Business Contact Number *<input name="business_contact" required value="<?=e((string)($creatorSellerAccount['business_contact']??''))?>"></label>
       <label>VAT Registration Status *<select name="vat_status" required><?php foreach(['VAT Registered','Non-VAT Registered'] as $v): ?><option value="<?=e($v)?>"<?=($creatorSellerAccount['vat_status']??'')===$v?' selected':''?>><?=e($v)?></option><?php endforeach; ?></select></label>
       <label>Registration Authority *<select name="registration_authority" required><?php foreach(['Department of Trade and Industry (DTI)','Security and Exchange Commission (SEC)','Cooperative Development Authority'] as $v): ?><option value="<?=e($v)?>"<?=($creatorSellerAccount['registration_authority']??'')===$v?' selected':''?>><?=e($v)?></option><?php endforeach; ?></select></label>
       <label>Seller Account Status<input class="creator-seller-status-readonly" value="<?=e((string)($creatorSellerAccount['application_status']??''))?>" readonly disabled></label>
      </div>
      <h4>Business Registration Certificate</h4><div class="creator-seller-edit-files">
       <?php $editRegistration=json_decode((string)($creatorSellerAccount['registration_files']??'[]'),true);$editRegistration=is_array($editRegistration)?$editRegistration:[];foreach($editRegistration as $i=>$file): ?><label class="creator-seller-edit-file"><span><?=e((string)($file['name']??basename((string)($file['path']??''))))?></span><span><a href="<?=e('../'.ltrim((string)($file['path']??''),'/'))?>" target="_blank" rel="noopener noreferrer">View</a><input type="checkbox" name="delete_files[]" value="registration_files:<?=$i?>"> Delete</span></label><?php endforeach; ?>
       <label class="creator-seller-file-upload">Add registration files<input type="file" name="registration_files[]" multiple></label>
      </div>
      <h4>Permits and Licenses</h4><div class="creator-seller-edit-checks">
       <?php $editPermits=json_decode((string)($creatorSellerAccount['permits_json']??'[]'),true);$editPermits=is_array($editPermits)?$editPermits:[];foreach(['Business Permit/Mayor\'s Permit','DHSUD License to Sell (LTS)','FDA License to Operate (LTO)','Sanitary Permit & Health Certificates','Fire Safety Inspection Certificate (FSIC)','Locational / Zoning Clearance','Barangay Clearance','BIR Certificate of Registration (COR / Form 2303)','Special / Ambulant / Bazaar Vendor Permits','Import Commodity Clearance (ICC)','Other Permits/Licenses'] as $v): ?><label><input type="checkbox" name="permits[]" value="<?=e($v)?>"<?=in_array($v,$editPermits,true)?' checked':''?>><?=e($v)?></label><?php endforeach; ?>
      </div><label class="creator-seller-edit-single">Other Permit / License<input id="seller-permit-other" name="permit_other" value="<?=e((string)($creatorSellerAccount['permit_other']??''))?>"<?=in_array('Other Permits/Licenses',$editPermits,true)?'':' disabled'?>></label>
      <div class="creator-seller-edit-files"><?php $editPermitFiles=json_decode((string)($creatorSellerAccount['permit_files']??'[]'),true);$editPermitFiles=is_array($editPermitFiles)?$editPermitFiles:[];foreach($editPermitFiles as $i=>$file): ?><label class="creator-seller-edit-file"><span><?=e((string)($file['name']??basename((string)($file['path']??''))))?></span><span><a href="<?=e('../'.ltrim((string)($file['path']??''),'/'))?>" target="_blank" rel="noopener noreferrer">View</a><input type="checkbox" name="delete_files[]" value="permit_files:<?=$i?>"> Delete</span></label><?php endforeach; ?><label class="creator-seller-file-upload">Add permits / licenses<input type="file" name="permit_files[]" multiple></label></div>
      <h4>Government-Issued IDs</h4><div class="creator-seller-edit-checks">
       <?php $editIds=json_decode((string)($creatorSellerAccount['government_ids_json']??'[]'),true);$editIds=is_array($editIds)?$editIds:[];foreach(['Philippine National ID','Philippine Passport','Driver’s License','PRC ID','Postal ID','Voter’s ID','SSS ID / UMID / MySSS Card','GSIS ID','PhilHealth ID','TIN ID','Pag-IBIG Loyalty Card Plus','Others'] as $v): ?><label><input type="checkbox" name="government_ids[]" value="<?=e($v)?>"<?=in_array($v,$editIds,true)?' checked':''?>><?=e($v)?></label><?php endforeach; ?>
      </div><label class="creator-seller-edit-single">Other Government ID<input id="seller-government-id-other" name="government_id_other" value="<?=e((string)($creatorSellerAccount['government_id_other']??''))?>"<?=in_array('Others',$editIds,true)?'':' disabled'?>></label>
      <div class="creator-seller-edit-files"><?php $editIdFiles=json_decode((string)($creatorSellerAccount['id_files']??'[]'),true);$editIdFiles=is_array($editIdFiles)?$editIdFiles:[];foreach($editIdFiles as $i=>$file): ?><label class="creator-seller-edit-file"><span><?=e((string)($file['name']??basename((string)($file['path']??''))))?></span><span><a href="<?=e('../'.ltrim((string)($file['path']??''),'/'))?>" target="_blank" rel="noopener noreferrer">View</a><input type="checkbox" name="delete_files[]" value="id_files:<?=$i?>"> Delete</span></label><?php endforeach; ?><label class="creator-seller-file-upload">Add government ID files<input type="file" name="id_files[]" multiple></label></div>
      <h4>Sworn Declaration and Terms</h4><div class="creator-seller-edit-grid">
       <fieldset class="creator-seller-sworn-options"><legend>Sworn Declaration *</legend><label><input type="radio" name="sworn_declaration" value="Yes"<?=($creatorSellerAccount['sworn_declaration']??'No')==='Yes'?' checked':''?> required> Yes</label><label><input type="radio" name="sworn_declaration" value="No"<?=($creatorSellerAccount['sworn_declaration']??'No')==='No'?' checked':''?> required> No</label></fieldset>
       <label class="creator-seller-file-upload">Add / Replace Sworn Declaration File<input type="file" name="sworn_file"></label>
      </div>
      <?php if(!empty($creatorSellerAccount['sworn_file_path'])): ?><label class="creator-seller-edit-file"><span><?=e(basename((string)$creatorSellerAccount['sworn_file_path']))?></span><span><a href="<?=e('../'.ltrim((string)$creatorSellerAccount['sworn_file_path'],'/'))?>" target="_blank" rel="noopener noreferrer">View</a><input type="checkbox" name="delete_sworn_file" value="1"> Delete</span></label><?php endif; ?>
      <label class="creator-seller-terms"><input id="seller-terms-accepted" type="checkbox" name="terms_accepted" value="1" required> I accept the Terms and Conditions / Data Privacy.</label>
      <div class="creator-seller-edit-actions"><button type="button" data-close-seller-info-edit>Cancel</button><button id="seller-update-info-button" type="submit" disabled>Update Info</button></div>
     </form>
    </div>
   </div>
   <?php elseif($sellerSection==='my-inventory'): ?>
<style>
.creator-inventory{font:11px Ubuntu,sans-serif;color:#f2e8ec}.creator-inventory-controls,.creator-inventory-pagination{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:12px 0}.creator-inventory-controls label{display:flex;align-items:center;gap:8px}.creator-inventory-controls input,.creator-inventory-controls select,.creator-inventory-modal input,.creator-inventory-modal select{padding:7px 9px;min-height:34px;box-sizing:border-box;border:1px solid #684553;border-radius:7px;background:#171115;color:#f5e9ed;font:11px Ubuntu,sans-serif}.creator-inventory-controls input{width:min(360px,55vw)}.creator-inventory-table-wrap{width:100%;max-width:100%;overflow-x:hidden;border:1px solid #4b303b;border-radius:9px}.creator-inventory-table{width:100%;min-width:0;max-width:100%;table-layout:fixed;border-collapse:collapse;color:#f2e8ec;font:11px Ubuntu,sans-serif}.creator-inventory-table th,.creator-inventory-table td{box-sizing:border-box;padding:7px 4px;border-bottom:1px solid #49313a;text-align:left;vertical-align:top;overflow-wrap:anywhere;word-break:normal;font-size:11px!important}.creator-inventory-table th,.creator-inventory-table td,.creator-inventory-table td small,.creator-inventory-table td strong,.creator-inventory-table td button{font-size:11px!important}.creator-inventory-table td small{display:block;margin-top:4px;color:#c8b4bc;font-size:11px!important}.creator-inventory-table th{background:#241820;color:#f1dce3}.creator-inventory-table th:first-child,.creator-inventory-table td:first-child{width:40px;text-align:center}.creator-inventory-table th:nth-child(2){width:24%}.creator-inventory-table th:nth-child(3){width:13%}.creator-inventory-table th:nth-child(4){width:23%}.creator-inventory-table th:nth-child(5){width:17%}.creator-inventory-table th:nth-child(6){width:160px}.creator-inventory-table small{display:block;margin-top:4px;color:#c8b4bc}.creator-inventory-variation{display:inline-block;padding:4px 7px;border:1px solid #68c4eb;border-radius:5px;background:#4bb4e129;color:#c7efff}.creator-inventory-product-cell{vertical-align:top!important;text-align:left!important}.creator-inventory-edit-batch{display:flex!important;width:max-content!important;max-width:100%;margin-top:7px!important;padding:5px 8px!important;border:1px solid rgba(226,174,111,.45)!important;border-radius:6px!important;background:#add8e6!important;color:#17242b!important;font:700 11px Ubuntu,sans-serif!important;cursor:pointer!important}.creator-inventory-status{display:inline-block;padding:4px 6px;border-radius:5px;background:#dc2626;color:white;font-weight:700}.creator-inventory-status.available{background:#22c55e;color:#082b15}.creator-inventory-status.on-hand{background:#3b82f6}.creator-inventory-status.reserved{background:#f59e0b;color:#2b1900}.creator-inventory-status.in-transit{background:#e5e7eb;color:#202124}.creator-inventory-status.expired{background:#111827}.creator-inventory-status.damaged{background:#9ca3af;color:#202124}.creator-inventory-status.quarantined{background:#eab308;color:#332600}.creator-inventory-reorder-status{display:inline-block;padding:4px 6px;border-radius:5px;font-weight:700;line-height:1.3}.creator-inventory-reorder-status.reorder-sufficient{background:#22c55e;color:#082b15}.creator-inventory-reorder-status.reorder-low-stock{background:#f59e0b;color:#2b1900}.creator-inventory-reorder-status.reorder-critical{background:#dc2626;color:#fff}.creator-inventory-reorder-status.reorder-on-order{background:#3b82f6;color:#fff}.creator-inventory-reorder-status.reorder-overstocked{background:#9ca3af;color:#202124}.creator-inventory-actions{display:flex;gap:5px;flex-wrap:wrap}.creator-inventory-actions button,.creator-inventory-pagination button,.creator-inventory-bulk button{padding:6px 8px;border:1px solid #684553;border-radius:6px;background:#21171d;color:#f0c4cf;font:600 11px Ubuntu,sans-serif;cursor:pointer}.creator-inventory-actions .add{background:#185b39;color:#c8f0d7}.creator-inventory-actions .edit{background:#add8e6;color:#17242b}
/* Match the Administrator Marketplace > Stock Levels & Locations Add Batch/Lot control exactly. */
.creator-inventory-table .creator-inventory-actions > button.add{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 112px!important;width:112px!important;min-width:112px!important;max-width:112px!important;
 min-height:28px!important;height:28px!important;max-height:28px!important;box-sizing:border-box!important;
 margin:0!important;padding:5px 8px!important;
 border:1px solid rgba(36,150,91,.38)!important;border-radius:999px!important;
 background:rgba(22,131,75,.16)!important;color:#c8f0d7!important;
 font:600 10px Ubuntu,sans-serif!important;letter-spacing:.02em!important;line-height:1!important;
 text-decoration:none!important;white-space:nowrap!important;cursor:pointer!important;
 transition:background .18s ease,border-color .18s ease,transform .18s ease!important;
}
.creator-inventory-table .creator-inventory-actions > button.add:hover{
 border-color:rgba(57,184,117,.7)!important;background:rgba(27,155,89,.28)!important;
 color:#e2f8e9!important;transform:translateY(-1px)!important;
}
.creator-inventory-table .creator-inventory-actions > button.add:focus-visible{
 outline:2px solid rgba(57,184,117,.75)!important;outline-offset:2px!important;
}.creator-inventory-bulk{display:flex;justify-content:flex-end;margin:10px 0}.creator-inventory-bulk button{background:#dc3545;color:white}.creator-inventory-bulk button:disabled{background:#555;color:#aaa}.creator-inventory-table input[type=checkbox]{accent-color:#b8324b}
/* Match My Inventory bulk controls to My Products: Delete Selected button and selection checkbox. */
#creator-inventory-delete-selected{
 border:1px solid rgba(226,174,111,.45)!important;
 border-radius:8px!important;
 background:linear-gradient(135deg,#9f263d,#68182d)!important;
 color:#fff!important;
 padding:10px 16px!important;
 font:800 11px Ubuntu,sans-serif!important;
 box-shadow:none!important;
 cursor:pointer;
}
#creator-inventory-delete-selected:not(:disabled):hover{
 background:linear-gradient(135deg,#b32d49,#7b1d35)!important;
}
#creator-inventory-delete-selected:disabled{
 background:linear-gradient(135deg,#9f263d,#68182d)!important;
 color:#fff!important;
 opacity:.48;
 cursor:not-allowed;
}
#creator-inventory-all,.creator-inventory-table .creator-inventory-check{
 appearance:none!important;
 -webkit-appearance:none!important;
 width:19px!important;
 height:19px!important;
 min-width:19px!important;
 min-height:19px!important;
 margin:0!important;
 border:1.5px solid #a72d48!important;
 border-radius:5px!important;
 background:linear-gradient(145deg,#35131f,#1b1016)!important;
 cursor:pointer;
 display:inline-grid!important;
 place-content:center!important;
 vertical-align:middle;
 box-sizing:border-box!important;
}
#creator-inventory-all:checked,.creator-inventory-table .creator-inventory-check:checked{
 background:linear-gradient(135deg,#8f243b,#c43d57)!important;
 border-color:#ed8498!important;
 box-shadow:0 0 0 2px rgba(190,52,75,.14)!important;
}
#creator-inventory-all:checked:after,.creator-inventory-table .creator-inventory-check:checked:after{
 content:"✓";
 font:700 13px Ubuntu,sans-serif;
 color:white;
}
#creator-inventory-all:indeterminate,.creator-inventory-table .creator-inventory-check:indeterminate{
 background:#a72d48!important;
}.creator-inventory-table tr.is-selected{background:#8b1f3024}.creator-inventory-pagination{font-size:10px;color:#c8b4bc}.creator-inventory-pagination>div{display:flex;align-items:center;gap:7px;flex-wrap:wrap}.creator-inventory-pagination>div>span{display:flex;align-items:center;gap:7px}.creator-inventory-pagination button:disabled{opacity:.4}.creator-inventory-pagination .active{background:#8f243b;color:white}.creator-inventory-modal{position:fixed;inset:0;z-index:10050;display:grid;place-items:center;padding:18px;background:#070407cc;backdrop-filter:blur(7px)}.creator-inventory-modal[hidden]{display:none!important}.creator-inventory-modal-card{width:min(720px,96vw);max-height:90vh;overflow:auto;padding:22px;border:1px solid #684553;border-radius:14px;background:linear-gradient(145deg,#2b1c24,#171116);box-shadow:0 25px 80px #0009;color:#f5e9ed;font:11px Ubuntu,sans-serif}
/* Match the Administrator Marketplace Inventory creation-success modal. */
.marketplace-category-delete-success-overlay{position:fixed;inset:0;z-index:10060;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(7,3,6,.78);backdrop-filter:blur(5px)}
.marketplace-category-delete-success-card{box-sizing:border-box;width:min(100%,575px);min-height:358px;padding:35px 38px 32px;border:1px solid rgba(191,89,112,.42);border-radius:20px;background:#170f14;color:#f5e9ed;box-shadow:0 24px 80px rgba(0,0,0,.6);display:flex;flex-direction:column;align-items:center;text-align:center}
.marketplace-category-delete-success-mark{width:66px;height:66px;box-sizing:border-box;border:2px solid #63d49b;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#79e3ad;font:400 48px/1 Ubuntu,sans-serif;margin:0 auto 17px}
.marketplace-category-delete-success-card h2{margin:0 0 15px;color:#f7e9ed;font:700 20px/1.35 Ubuntu,sans-serif}
.marketplace-category-delete-success-card p{margin:0;color:#e9dce1;font:400 15px/1.55 Ubuntu,sans-serif}
.marketplace-category-delete-success-card p strong.marketplace-category-delete-name{color:#e34b62!important;font-weight:800!important}
.marketplace-category-delete-success-card p strong.marketplace-subcategory-delete-name{color:#f0c84b!important;font-weight:800!important}
.marketplace-category-delete-success-ok{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;margin-top:auto;min-width:75px;height:59px;padding:0 22px;border:0;border-radius:999px;background:#c52f43;color:#120b0e;font:700 14px/1 Ubuntu,sans-serif;text-align:center;text-decoration:none;vertical-align:middle;cursor:pointer}
.marketplace-category-delete-success-ok:hover{background:#dc4055}
@media(max-width:520px){.marketplace-category-delete-success-card{min-height:320px;padding:28px 22px 25px}.marketplace-category-delete-success-card h2{font-size:18px}.marketplace-category-delete-success-card p{font-size:14px}}

.creator-inventory-add-overlay{position:fixed!important;inset:0!important;z-index:2147482000!important;display:grid!important;place-items:center!important;padding:20px!important;background:rgba(5,3,7,.82)!important;backdrop-filter:blur(10px)!important}
.creator-inventory-add-overlay[hidden]{display:none!important}
.creator-inventory-add-card{width:min(1050px,96vw)!important;max-width:1050px!important;max-height:88vh!important;overflow:auto!important;box-sizing:border-box!important;padding:22px!important}
.creator-inventory-add-card h3{margin:0 0 14px!important;color:#fff!important;font:800 19px Ubuntu,sans-serif!important}
.creator-inventory-product-summary{margin:0 0 16px!important;padding:10px 12px!important;border:1px solid rgba(225,185,55,.24)!important;border-radius:9px!important;background:rgba(225,185,55,.045)!important;color:#d7cbd0!important;font:400 12px/1.6 Ubuntu,sans-serif!important}
.creator-inventory-product-summary strong{color:#f0c94a!important;font-weight:800!important}
#ci-product{color:#f0c94a!important;font-weight:800!important}
.creator-inventory-add-form{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:12px!important;margin:0!important;padding:16px!important;border:1px solid rgba(255,255,255,.12)!important;border-radius:13px!important;background:rgba(255,255,255,.025)!important}
.creator-inventory-add-form>label{display:flex!important;flex-direction:column!important;gap:6px!important;min-width:0!important;color:#d7cbd0!important;font:12px Ubuntu,sans-serif!important}
.creator-inventory-add-form>label>input,.creator-inventory-add-form>label>select{width:100%!important;min-width:0!important;box-sizing:border-box!important;padding:10px 11px!important;border:1px solid #684553!important;border-radius:8px!important;background:#171317!important;color:#fff!important;font:12px Ubuntu,sans-serif!important}
.creator-inventory-add-form input[readonly],.creator-inventory-add-form select:disabled{background:#29252a!important;color:#d8d1d7!important;cursor:not-allowed!important}
.creator-inventory-add-form>.wide{grid-column:1/-1!important}
.creator-inventory-formula-fieldset{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px!important;margin:2px 0!important;padding:14px!important;border:1px solid rgba(190,65,91,.48)!important;border-radius:10px!important;background:rgba(90,24,42,.12)!important}
.creator-inventory-formula-fieldset legend{padding:0 8px!important;color:#f0c5d0!important;font-size:13px!important;font-weight:700!important}
.creator-inventory-formula-fieldset>label{display:grid!important;gap:6px!important;min-width:0!important;color:#d7cbd0!important}
.creator-inventory-formula-fieldset>label>input{width:100%!important;box-sizing:border-box!important;padding:10px 11px!important;border:1px solid #684553!important;border-radius:8px!important;background:#171317!important;color:#fff!important;font:12px Ubuntu,sans-serif!important}
.creator-inventory-formula-fieldset>label>input[readonly]{background:#29252a!important;color:#d8d1d7!important}
.creator-inventory-formula-note,.creator-inventory-formula-equation{grid-column:1/-1!important}
.creator-inventory-formula-note{margin:0!important;color:#bbaeb4!important;font-size:11px!important;line-height:1.5!important}
.creator-inventory-formula-equation{margin:-6px 0 2px!important;padding:9px 11px!important;border-left:3px solid #a83b55!important;border-radius:4px!important;background:rgba(168,59,85,.10)!important;color:#f1dce2!important;font-size:11px!important;font-weight:600!important;line-height:1.6!important}
.creator-inventory-add-form .creator-inventory-modal-actions{grid-column:1/-1!important;display:flex!important;justify-content:flex-end!important;gap:9px!important;margin-top:7px!important}
#creator-seller-inventory-cancel,#creator-seller-inventory-save{box-sizing:border-box!important;width:110px!important;min-width:110px!important;flex:0 0 110px!important;border:1px solid rgba(226,174,111,.45)!important;border-radius:8px!important;background:linear-gradient(135deg,#9f263d,#68182d)!important;color:#fff!important;padding:10px 16px!important;font:800 11px Ubuntu,sans-serif!important;box-shadow:none!important}
#creator-seller-inventory-cancel{background:transparent!important;color:#f2dce2!important;border-color:rgba(226,174,111,.55)!important}
#creator-seller-inventory-cancel:hover{background:rgba(255,255,255,.06)!important;border-color:rgba(226,174,111,.8)!important}
#creator-seller-inventory-save:not(:disabled):hover{background:linear-gradient(135deg,#b32d49,#7b1d35)!important}
#creator-seller-inventory-save:disabled{opacity:.55;cursor:not-allowed}
@media(max-width:850px){.creator-inventory-add-form{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:640px){.creator-inventory-add-form{grid-template-columns:1fr!important}.creator-inventory-add-form>.wide{grid-column:1!important}.creator-inventory-formula-fieldset{grid-template-columns:1fr!important}.creator-inventory-add-card{padding:15px!important}}
.creator-inventory-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.creator-inventory-grid label{display:grid;gap:5px;color:#e4cbd3}.creator-inventory-grid .wide{grid-column:1/-1}.creator-inventory-modal-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:16px}.creator-inventory-modal-actions button{padding:7px 14px;border:1px solid #72505d;border-radius:6px;background:transparent;color:#f3dce3}.creator-inventory-modal-actions .primary{background:#add8e6;color:#17242b}.creator-inventory-modal-actions .danger{background:#dc3545;color:white}@media(max-width:650px){.creator-inventory-grid{grid-template-columns:1fr}.creator-inventory-grid .wide{grid-column:auto}}
</style>
<div class="creator-seller-content-heading"><div><div class="eyebrow">Products</div><h3>My Inventory</h3><p class="muted">Stock Levels &amp; Locations for your Seller Account products.</p></div><span class="creator-seller-products-count"><?=count($creatorSellerInventoryGroups)?> product / variation groups</span></div>
<?php if($creatorSellerProductActionError!==''): ?><div class="creator-seller-product-alert"><?=e($creatorSellerProductActionError)?></div><?php endif; ?><?php if(is_array($creatorInventorySaved)&&($creatorInventorySaved['type']??'')==='add'): ?><div class="marketplace-category-delete-success-overlay creator-inventory-add-success" id="creator-inventory-save-success"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="creator-inventory-save-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="creator-inventory-save-success-title">Add Inventory Successful</h2><p>You have successfully created an inventory record for <strong class="marketplace-category-delete-name"><?=e((string)($creatorInventorySaved['product_name']??''))?></strong> / <strong class="marketplace-subcategory-delete-name"><?=e((string)($creatorInventorySaved['product_id']??''))?></strong><?=((string)($creatorInventorySaved['variation']??''))!==''?' / <strong class="marketplace-subcategory-delete-name">'.e((string)$creatorInventorySaved['variation']).'</strong>':''?>.</p><a class="marketplace-category-delete-success-ok" href="workspace.php?page=my-seller-page&amp;seller_section=my-inventory">OK</a></section></div><?php elseif(is_array($creatorInventorySaved)&&($creatorInventorySaved['type']??'')==='edit'): ?><div class="marketplace-category-delete-success-overlay" id="creator-inventory-save-success"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="creator-inventory-save-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="creator-inventory-save-success-title">Update Inventory Successful</h2><p>Inventory records of <strong class="marketplace-category-delete-name"><?=e((string)($creatorInventorySaved['product_name']??''))?></strong> with product ID <strong class="marketplace-subcategory-delete-name"><?=e((string)($creatorInventorySaved['product_id']??''))?></strong> has been successfully updated.</p><a class="marketplace-category-delete-success-ok" href="workspace.php?page=my-seller-page&amp;seller_section=my-inventory">OK</a></section></div><?php endif; ?><?php if($creatorInventoryDeleted): ?><div class="marketplace-category-delete-success-overlay" id="creator-inventory-delete-success"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="creator-inventory-delete-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="creator-inventory-delete-success-title">Delete Inventory Successful</h2><p><?php if($creatorInventoryDeleted===1): $deletedInventory=$creatorInventoryDeletedDetails[0]??[]; ?>The inventory record for <strong class="marketplace-category-delete-name"><?=e((string)($deletedInventory['product_name']??''))?></strong> with product ID <strong class="marketplace-subcategory-delete-name"><?=e((string)($deletedInventory['product_code']??''))?></strong> has been successfully deleted<?php else: ?><strong class="marketplace-category-delete-name"><?=number_format($creatorInventoryDeleted)?></strong> selected inventory records have been successfully deleted<?php endif; ?>.</p><a class="marketplace-category-delete-success-ok" href="workspace.php?page=my-seller-page&amp;seller_section=my-inventory">OK</a></section></div><?php endif; ?>
<section class="creator-seller-products-panel creator-inventory">
<div class="creator-inventory-controls"><label>Filter inventory <input id="creator-inventory-filter" type="search" placeholder="Search product, variation, batch, status..."></label><label>Show <select id="creator-inventory-size"><option>10</option><option>25</option><option>50</option><option>100</option></select> entries</label></div>
<div class="creator-inventory-pagination"><span id="creator-inventory-info-top"></span><div><button data-page="first" type="button">First</button><button data-page="prev" type="button">Previous</button><span id="creator-inventory-pages-top"></span><button data-page="next" type="button">Next</button><button data-page="last" type="button">Last</button></div></div>
<div class="creator-inventory-bulk"><button type="button" id="creator-inventory-delete-selected" disabled>Delete Selected</button></div>
<form id="creator-inventory-delete-form" method="post" action="workspace.php?page=my-seller-page&amp;seller_section=my-inventory"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="creator_inventory_delete"></form>
<div class="creator-seller-delete-confirm-overlay" id="creator-inventory-delete-confirm-modal" hidden><section class="creator-seller-delete-modal" role="dialog" aria-modal="true" aria-labelledby="creator-inventory-delete-confirm-title"><div class="creator-seller-delete-notice-icon" aria-hidden="true">!</div><h3 id="creator-inventory-delete-confirm-title">Delete Confirmation Notice</h3><p id="creator-inventory-delete-confirm-copy"></p><div id="creator-inventory-delete-confirm-list" class="creator-inventory-delete-preview-list"></div><div class="creator-seller-delete-modal-actions users-delete-modal-actions"><button type="button" class="btn light" id="creator-inventory-delete-cancel">Cancel</button><button type="button" class="btn bulk-delete" id="creator-inventory-delete-confirm">Delete</button></div></section></div>
<div class="creator-inventory-table-wrap"><table class="creator-inventory-table"><thead><tr><th><input type="checkbox" id="creator-inventory-all"></th><th>PRODUCT INFORMATION</th><th>BATCH NO. / LOT NO.</th><th>STOCK INFORMATION</th><th>REORDER INFORMATION</th><th>ACTIONS</th></tr></thead><tbody>
<?php foreach($creatorSellerInventoryGroups as $g): $groupBatches=$g['batches']?:[null]; $groupRowspan=count($groupBatches); $groupFirst=true; foreach($groupBatches as $b): $sc=$b?strtolower(str_replace(' ','-',(string)$b['stock_status'])):'out-of-stock'; $rs=$b?strtolower(str_replace(' ','-',(string)($b['status']??'Sufficient'))):'sufficient'; ?><tr data-inventory-group="<?=e((string)$g['pid'].'|'.(string)($g['vid']??0))?>" data-search="<?=e(strtolower((string)$g['product_name'].' '.(string)$g['product_code'].' '.(string)($g['variation_label']??'').' '.(string)($b['batch_number']??'')))?>" data-name="<?=e((string)$g['product_name'])?>" data-code="<?=e((string)$g['product_code'])?>" data-batch="<?=e((string)($b['batch_number']??''))?>">
<td><?php if($b): ?><input class="creator-inventory-check" type="checkbox" value="<?=(int)$b['iid']?>"><?php else: ?>—<?php endif; ?></td>
<?php if($groupFirst): ?><td rowspan="<?=$groupRowspan?>" class="creator-inventory-product-cell"><strong><?=e((string)$g['product_name'])?></strong><small>Product ID: <?=e((string)$g['product_code'])?> / Barcode: <?=e((string)($g['barcode_value']??'—'))?></small><small>Brand / Model: <?=e(trim((string)$g['brand'].' / '.(string)$g['model'],' /'))?></small><small class="creator-inventory-variation">Variation: <?=e((string)($g['variation_label']??'—'))?></small><small>Retail Price: ₱<?=number_format((float)$g['retail_price'],2)?> | Selling Price: ₱<?=number_format((float)$g['selling_price'],2)?></small></td><?php endif; ?>
<td><?php if($b): ?><strong><?=e((string)$b['batch_number'])?></strong><small>Added: <?=number_format((float)$b['added_quantity'],2)?></small><button type="button" class="edit creator-inventory-edit-batch" data-edit data-id="<?=(int)$b['iid']?>" data-pid="<?=(int)$g['pid']?>" data-vid="<?=(int)($g['vid']??0)?>" data-product="<?=e((string)$g['product_name'])?>" data-code="<?=e((string)$g['product_code'])?>" data-brand="<?=e((string)($g['brand']??''))?>" data-model="<?=e((string)($g['model']??''))?>" data-variation="<?=e((string)($g['variation_label']??''))?>" data-batch="<?=e((string)$b['batch_number'])?>" data-quantity="<?=e((string)$b['added_quantity'])?>" data-retail-price="<?=e((string)$g['retail_price'])?>" data-stock="<?=e((string)$b['stock_on_hand'])?>" data-sold="<?=e((string)$b['sold'])?>" data-status="<?=e((string)$b['stock_status'])?>" data-location="<?=e((string)($b['storage_location']??''))?>" data-target="<?=e((string)$b['target_stock_level'])?>" data-on="<?=e((string)$b['on_order_stock'])?>" data-back="<?=e((string)$b['backorders'])?>" data-avg="<?=e((string)$b['average_daily_usage'])?>" data-max="<?=e((string)$b['max_daily_usage'])?>" data-al="<?=e((string)$b['average_lead_time'])?>" data-ml="<?=e((string)$b['max_lead_time'])?>" data-exp="<?=e((string)($b['expiration_date']??''))?>">Edit Batch/Lot</button><?php else: ?>No batch record<?php endif; ?></td>
<td><?php if($b): ?><div><strong>Stock Status:</strong> <span class="creator-inventory-status <?=e($sc)?>"><?=e((string)($b['stock_status']??'Out of Stock'))?></span></div><small><strong>Added Quantity:</strong> <?=number_format((float)($b['added_quantity']??0),2)?></small><small><strong>Safety Stock Level:</strong> <?=number_format((float)($b['safety_stock_level']??0),2)?></small><small><strong>Stock on Hand:</strong> <?=number_format((float)($b['stock_on_hand']??0),2)?></small><small><strong>On Order Stock:</strong> <?=number_format((float)($b['on_order_stock']??0),2)?></small><?php else: ?>—<?php endif; ?></td>
<td><?php if($b): ?><small><strong>Reorder Status:</strong> <span class="creator-inventory-reorder-status reorder-<?=e($rs)?>"><?=e((string)($b['status']??'Sufficient'))?></span></small><small><strong>Reorder Quantity:</strong> <?=number_format((float)($b['reorder_quantity']??0),2)?></small><small><strong>Reorder Point:</strong> <?=number_format((float)($b['reorder_point']??0),2)?></small><?php else: ?>—<?php endif; ?></td>
<td><div class="creator-inventory-actions"><?php if($groupFirst): ?><button type="button" class="add" data-add data-pid="<?=(int)$g['pid']?>" data-vid="<?=(int)($g['vid']??0)?>" data-product="<?=e((string)$g['product_name'])?>" data-code="<?=e((string)$g['product_code'])?>" data-selling-price="<?=e((string)$g['selling_price'])?>" data-variation="<?=e((string)($g['variation_label']??''))?>">Add Batch/Lot</button><?php endif; ?><?php if($b): ?><button type="button" data-view data-product="<?=e((string)$g['product_name'])?>" data-code="<?=e((string)$g['product_code'])?>" data-batch="<?=e((string)$b['batch_number'])?>" data-stock="<?=e((string)$b['stock_on_hand'])?>" data-status="<?=e((string)$b['stock_status'])?>" data-location="<?=e((string)($b['storage_location']??''))?>">View</button><?php endif; ?></div></td></tr><?php $groupFirst=false; endforeach; endforeach; ?></tbody></table></div>
<div class="creator-inventory-pagination"><span id="creator-inventory-info-bottom"></span><div><button data-page="first" type="button">First</button><button data-page="prev" type="button">Previous</button><span id="creator-inventory-pages-bottom"></span><button data-page="next" type="button">Next</button><button data-page="last" type="button">Last</button></div></div></section>
<div class="creator-inventory-modal" id="creator-inventory-view-modal" hidden><div class="creator-inventory-modal-card" role="dialog" aria-modal="true"><h3>Inventory Details</h3><div id="creator-inventory-view-content"></div><div class="creator-inventory-modal-actions"><button type="button" data-close>Close</button></div></div></div>
<div class="creator-inventory-modal creator-inventory-add-overlay" id="creator-inventory-form-modal" hidden>
 <section class="creator-inventory-modal-card creator-inventory-add-card" role="dialog" aria-modal="true" aria-labelledby="creator-inventory-form-title">
  <h3 id="creator-inventory-form-title">Add Inventory</h3>
  <p class="creator-inventory-product-summary" id="ci-product-summary">You are about to add inventory records for the selected product.</p>
  <form method="post" action="workspace.php?page=my-seller-page&amp;seller_section=my-inventory" id="creator-inventory-form" class="creator-inventory-add-form">
   <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="creator_inventory_save"><input type="hidden" name="inventory_id" id="ci-id" value="0"><input type="hidden" name="inventory_product_id" id="ci-pid"><input type="hidden" name="inventory_variation_id" id="ci-vid"><input type="hidden" name="sold" id="ci-sold-hidden" value="0">
   <label class="wide">Product / Variation<input id="ci-product" readonly></label>
   <label class="wide">Batch No. / Lot No. *<input name="batch_number" id="ci-batch" required maxlength="100" placeholder="Enter batch/lot number"></label>
   <label id="ci-qty-label">Quantity to Add *<input type="text" inputmode="decimal" name="quantity_to_add" id="ci-qty" required value=""></label>
   <label id="ci-add-qty-label" hidden>Add Quantity<input type="text" inputmode="decimal" name="add_quantity" id="ci-add-qty" value="" placeholder="Enter additional quantity"></label>
   <label>Current Stock on Hand<input type="text" id="ci-current-stock" readonly value="0.00"></label>
   <label>Stock Value<input type="text" id="ci-stock-value" readonly value=""></label>
   <fieldset class="wide creator-inventory-formula-fieldset"><legend>A. Safety Stock Level</legend>
    <p class="creator-inventory-formula-note">Calculated automatically using maximum demand and lead time compared with average demand and lead time.</p>
    <p class="creator-inventory-formula-equation">Safety Stock Level = (Max Daily Usage × Max Lead Time) − (Average Daily Usage × Average Lead Time)</p>
    <label>Average Daily Usage (quantity/day)<input type="text" inputmode="decimal" name="average_daily_usage" id="ci-avg" value=""></label>
    <label>Max Daily Usage (quantity/day)<input type="text" inputmode="decimal" name="max_daily_usage" id="ci-max" value=""></label>
    <label>Average Lead Time (number of days)<input type="text" inputmode="decimal" name="average_lead_time" id="ci-al" value=""></label>
    <label>Max Lead Time (number of days)<input type="text" inputmode="decimal" name="max_lead_time" id="ci-ml" value=""></label>
    <label>Safety Stock Level<input type="text" name="safety_stock_level" id="ci-safety" readonly value=""></label>
    <label>Reorder Point<input type="text" name="reorder_point" id="ci-reorder-point" readonly value=""></label>
   </fieldset>
   <fieldset class="wide creator-inventory-formula-fieldset"><legend>B. Reorder Quantity</legend>
    <p class="creator-inventory-formula-note">Calculated automatically from target stock, stock on hand, incoming stock, and backorders.</p>
    <p class="creator-inventory-formula-equation">Reorder Quantity = Target Stock Level − (Stock on Hand + On Order Stock − Backorders)</p>
    <label id="ci-stock-label" hidden>Stock on Hand<input type="text" name="stock_on_hand" id="ci-stock" value=""></label>
    <label>Target Stock Level<input type="text" name="target_stock_level" id="ci-target" value=""></label>
    <label>On Order Stock<input type="text" name="on_order_stock" id="ci-on" value=""></label>
    <label>Backorders<input type="text" name="backorders" id="ci-back" value=""></label>
    <label>Reorder Quantity<input type="text" name="reorder_quantity" id="ci-reorder-quantity" readonly value=""></label>
   </fieldset>
   <label>Expiration Date<div class="marketplace-inventory-date-wrap"><input type="text" id="ci-exp-display" placeholder="MMMM dd, YYYY" readonly autocomplete="off" aria-label="Expiration Date, formatted as Month day, year"><button type="button" class="marketplace-inventory-date-trigger" id="ci-exp-trigger" aria-label="Choose expiration date"><span aria-hidden="true">▦</span></button><input type="date" id="ci-exp-picker" aria-hidden="true" tabindex="-1"></div><input type="hidden" name="expiration_date" id="ci-exp"></label>
   <label>Reorder Status<select id="ci-reorder-status" disabled aria-disabled="true"><option>Sufficient</option><option>Low Stock</option><option>Critical</option><option>On Order</option><option>Overstocked</option></select><input type="hidden" name="inventory_status" id="ci-status-hidden" value="Sufficient"></label>
   <label>Stock Status<select name="stock_status" id="ci-status" required><option>Available</option><option>On Hand</option><option>Reserved</option><option>In Transit</option><option>Expired</option><option>Damaged</option><option>Quarantined</option><option>Out of Stock</option></select></label>
   <div class="wide creator-inventory-modal-actions"><button type="button" data-close id="creator-seller-inventory-cancel">Cancel</button><button type="submit" id="creator-seller-inventory-save">Save</button></div>
  </form>
 </section>
</div>
<script>
(()=>{const t=document.querySelector('.creator-inventory-table');if(!t)return;const rows=[...t.querySelectorAll('tbody tr')],filter=document.getElementById('creator-inventory-filter'),size=document.getElementById('creator-inventory-size'),all=document.getElementById('creator-inventory-all'),del=document.getElementById('creator-inventory-delete-selected');let page=1,confirmed=false;const boxes=()=>[...t.querySelectorAll('.creator-inventory-check')],chosen=()=>boxes().filter(b=>b.checked),inventoryGroups=(()=>{const groups=new Map();rows.forEach(r=>{const key=r.dataset.inventoryGroup||('row-'+rows.indexOf(r));if(!groups.has(key))groups.set(key,[]);groups.get(key).push(r);});return [...groups.values()];})(),matches=()=>{const q=(filter.value||'').toLowerCase().trim();return inventoryGroups.map(group=>{if(!q)return {rows:group,batchOnly:false};const batchMatches=group.filter(r=>(r.dataset.batch||'').toLowerCase().includes(q));if(batchMatches.length)return {rows:batchMatches,batchOnly:true};const productMatch=group.some(r=>(r.dataset.search||r.textContent).toLowerCase().includes(q));return productMatch?{rows:group,batchOnly:false}:null;}).filter(Boolean);};const sync=()=>{const b=boxes(),c=chosen();del.disabled=!c.length;all.checked=b.length>0&&c.length===b.length;all.indeterminate=c.length>0&&c.length<b.length;b.forEach(x=>x.closest('tr').classList.toggle('is-selected',x.checked));};const render=()=>{const m=matches(),per=+size.value||10,pages=Math.max(1,Math.ceil(m.length/per));page=Math.min(page,pages);const start=(page-1)*per,pageResults=m.slice(start,start+per),visibleRows=new Set(pageResults.flatMap(result=>result.rows));t.querySelectorAll('.creator-inventory-product-search-clone').forEach(cell=>cell.remove());t.querySelectorAll('td.creator-inventory-product-cell').forEach(cell=>cell.hidden=false);pageResults.filter(result=>result.batchOnly).forEach(result=>{const source=inventoryGroups.find(group=>group.includes(result.rows[0]))?.map(row=>row.querySelector('td.creator-inventory-product-cell')).find(Boolean);if(!source||!result.rows.length)return;source.hidden=true;const clone=source.cloneNode(true);clone.hidden=false;clone.classList.add('creator-inventory-product-search-clone');clone.rowSpan=result.rows.length;result.rows[0].insertBefore(clone,result.rows[0].children[1]||null);});rows.forEach(r=>r.hidden=!visibleRows.has(r));const info=m.length?'Showing '+(start+1)+'–'+Math.min(start+per,m.length)+' of '+m.length+' variations':'Showing 0–0 of 0 variations';['top','bottom'].forEach(pos=>{document.getElementById('creator-inventory-info-'+pos).textContent=info;const holder=document.getElementById('creator-inventory-pages-'+pos);holder.replaceChildren();for(let n=Math.max(1,page-3);n<=Math.min(pages,page+3);n++){const b=document.createElement('button');b.type='button';b.textContent=n;b.className=n===page?'active':'';b.onclick=()=>{page=n;render();};holder.append(b);}});sync();};filter.oninput=()=>{page=1;render();};size.onchange=()=>{page=1;render();};document.querySelectorAll('[data-page]').forEach(b=>b.onclick=()=>{const p=Math.max(1,Math.ceil(matches().length/(+size.value||10)));page=b.dataset.page==='first'?1:b.dataset.page==='prev'?Math.max(1,page-1):b.dataset.page==='next'?Math.min(p,page+1):p;render();});all.onchange=()=>{boxes().forEach(b=>b.checked=all.checked);sync();};t.onchange=e=>{if(e.target.matches('.creator-inventory-check'))sync();};const show=id=>{const modal=document.getElementById(id);modal.hidden=false;if(id==='creator-inventory-form-modal'){window.scrollTo(0,0);const card=modal.querySelector('.creator-inventory-add-card');if(card)card.scrollTop=0;requestAnimationFrame(()=>{window.scrollTo(0,0);if(card)card.scrollTop=0;});}},hide=()=>document.querySelectorAll('.creator-inventory-modal').forEach(m=>m.hidden=true);document.querySelectorAll('[data-close]').forEach(b=>b.onclick=hide);const form=document.getElementById('creator-inventory-form');
const num=id=>{const n=parseFloat(String(document.getElementById(id)?.value||'').replace(/,/g,''));return Number.isFinite(n)?n:0;};
const fmt=n=>Math.max(0,n).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const updateAddCalculations=()=>{const qty=form.dataset.mode==='edit'?num('ci-add-qty'):num('ci-qty'),base=Number(form.dataset.originalStock||0),stock=form.dataset.mode==='edit'?base+qty:qty,avg=num('ci-avg'),max=num('ci-max'),al=num('ci-al'),ml=num('ci-ml'),on=num('ci-on'),back=num('ci-back'),target=num('ci-target');const safety=Math.max(0,max*ml-avg*al),rp=avg*al+safety,rq=Math.max(0,target-(stock+on-back));document.getElementById('ci-stock').value=(form.dataset.mode==='edit'||document.getElementById('ci-qty').value!=='')?fmt(stock):'';document.getElementById('ci-current-stock').value=fmt(stock);document.getElementById('ci-stock-value').value=(form.dataset.mode==='edit'||document.getElementById('ci-qty').value!=='')?fmt(stock*Number(form.dataset.mode==='edit'?(form.dataset.retailPrice||0):(form.dataset.sellingPrice||0))):'';document.getElementById('ci-safety').value=(avg||max||al||ml)?fmt(safety):'';document.getElementById('ci-reorder-point').value=(avg||max||al||ml)?fmt(rp):'';document.getElementById('ci-reorder-quantity').value=(target||on||back||qty)?fmt(rq):'';const status=on>0?'On Order':(rp>0&&stock<rp*.2?'Critical':(rp>0&&stock<rp?'Low Stock':(rp>0&&stock>rp*1.2?'Overstocked':'Sufficient')));const reorderStatus=document.getElementById('ci-reorder-status');reorderStatus.value=status;reorderStatus.classList.remove('reorder-sufficient','reorder-low-stock','reorder-critical','reorder-on-order','reorder-overstocked');const reorderStatusClass={'Sufficient':'reorder-sufficient','Low Stock':'reorder-low-stock','Critical':'reorder-critical','On Order':'reorder-on-order','Overstocked':'reorder-overstocked'}[status]||'reorder-sufficient';reorderStatus.classList.add(reorderStatusClass);document.getElementById('ci-status-hidden').value=status;};
['ci-qty','ci-add-qty','ci-avg','ci-max','ci-al','ci-ml','ci-target','ci-on','ci-back'].forEach(id=>document.getElementById(id)?.addEventListener('input',updateAddCalculations));
const expirationDisplay=document.getElementById('ci-exp-display');const expirationPicker=document.getElementById('ci-exp-picker');const formatExpirationDate=value=>{if(!value)return '';const parts=value.split('-').map(Number);if(parts.length!==3||!parts.every(Number.isFinite))return '';return new Date(parts[0],parts[1]-1,parts[2]).toLocaleDateString('en-US',{month:'long',day:'2-digit',year:'numeric'});};const openExpirationPicker=()=>{if(typeof expirationPicker.showPicker==='function'){try{expirationPicker.showPicker();return;}catch(e){}}expirationPicker.focus();expirationPicker.click();};expirationDisplay.addEventListener('click',openExpirationPicker);document.getElementById('ci-exp-trigger').addEventListener('click',openExpirationPicker);expirationPicker.addEventListener('change',()=>{document.getElementById('ci-exp').value=expirationPicker.value;expirationDisplay.value=formatExpirationDate(expirationPicker.value);});const open=(mode,d)=>{form.reset();document.getElementById('ci-id').value=mode==='edit'?d.id:0;document.getElementById('ci-pid').value=d.pid;document.getElementById('ci-vid').value=d.vid||0;document.getElementById('ci-product').value=d.product+(d.variation?' / '+d.variation:'');document.getElementById('ci-batch').value=d.batch||'';document.getElementById('ci-batch').readOnly=mode==='edit';document.getElementById('ci-qty-label').hidden=false;document.getElementById('ci-qty-label').firstChild.textContent=mode==='edit'?'Added Quantity (Latest Update)':'Quantity to Add *';document.getElementById('ci-qty').value=d.quantity??'';document.getElementById('ci-qty').required=mode!=='edit';document.getElementById('ci-qty').readOnly=mode==='edit';document.getElementById('ci-add-qty-label').hidden=mode!=='edit';document.getElementById('ci-add-qty').value='';document.getElementById('ci-stock-label').hidden=mode!=='edit';document.getElementById('ci-stock').readOnly=true;form.dataset.mode=mode;form.dataset.originalStock=mode==='edit'?(d.stock||'0'):'0';form.dataset.retailPrice=mode==='edit'?(d.retailPrice||'0'):'0';document.getElementById('ci-sold-hidden').value=mode==='edit'?(d.sold??'0'):'0';[['stock','stock'],['location','location'],['status','status'],['target','target'],['on','on'],['back','back'],['avg','avg'],['max','max'],['al','al'],['ml','ml'],['exp','exp']].forEach(([id,k])=>{const el=document.getElementById('ci-'+id);if(el)el.value=d[k]??(k==='status'?'Available':'');});expirationPicker.value=document.getElementById('ci-exp').value||'';expirationDisplay.value=formatExpirationDate(expirationPicker.value);const summary=document.getElementById('ci-product-summary');summary.replaceChildren();const addText=value=>summary.appendChild(document.createTextNode(value));const addValue=value=>{const strong=document.createElement('strong');strong.textContent=value||'—';summary.appendChild(strong);};if(mode==='edit'){addText('You are updating inventory records for the Product Name: ');addValue(d.product);addText(' with Brand/Model: ');addValue(d.brand);addText(' / ');addValue(d.model);addText(' under Product ID: ');addValue(d.code);}else{addText('Add inventory for ');addValue(d.product);if(d.variation){addText(' / ');addValue(d.variation);}}document.getElementById('creator-inventory-form-title').textContent=mode==='edit'?'Edit Inventory':'Add Inventory';document.getElementById('creator-seller-inventory-save').textContent=mode==='edit'?'Update Inventory':'Save';updateAddCalculations();show('creator-inventory-form-modal');};
document.querySelectorAll('[data-add]').forEach(btn=>btn.onclick=()=>{form.dataset.sellingPrice=btn.dataset.sellingPrice||'0';open('add',{pid:btn.dataset.pid,vid:btn.dataset.vid,product:btn.dataset.product,variation:btn.dataset.variation});const summary=document.getElementById('ci-product-summary');summary.textContent='';const addSummaryText=value=>summary.appendChild(document.createTextNode(value));const addSummaryValue=value=>{const strong=document.createElement('strong');strong.textContent=value||'';summary.appendChild(strong);};addSummaryText('You are about to add inventory records for the Product Name: ');addSummaryValue(btn.dataset.product);addSummaryText(' with Product ID: ');addSummaryValue(btn.dataset.code);if(btn.dataset.variation){addSummaryText(' | Variation: ');addSummaryValue(btn.dataset.variation);}});
document.querySelectorAll('[data-edit]').forEach(b=>b.onclick=()=>open('edit',{id:b.dataset.id,pid:b.dataset.pid,vid:b.dataset.vid,product:b.dataset.product,brand:b.dataset.brand,model:b.dataset.model,code:b.dataset.code,variation:b.dataset.variation,batch:b.dataset.batch,quantity:b.dataset.quantity,retailPrice:b.dataset.retailPrice,stock:b.dataset.stock,sold:b.dataset.sold,location:b.dataset.location,status:b.dataset.status,target:b.dataset.target,on:b.dataset.on,back:b.dataset.back,avg:b.dataset.avg,max:b.dataset.max,al:b.dataset.al,ml:b.dataset.ml,exp:b.dataset.exp}));document.querySelectorAll('[data-view]').forEach(b=>b.onclick=()=>{document.getElementById('creator-inventory-view-content').innerHTML=[['Product',b.dataset.product],['Product Code',b.dataset.code],['Batch / Lot',b.dataset.batch],['Stock on Hand',b.dataset.stock],['Status',b.dataset.status],['Location',b.dataset.location||'—']].map(([k,v])=>'<p><strong>'+k+':</strong> '+String(v).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]))+'</p>').join('');show('creator-inventory-view-modal');});render();})();
</script>
   <?php elseif($sellerSection==='my-products'): ?>
   <div class="creator-seller-content-heading creator-seller-products-heading">
    <div><div class="eyebrow">Products</div><h3>My Products</h3><p class="muted">Master Catalog of products assigned to your Seller Account.</p></div>
    <div class="creator-seller-products-heading-actions"><span class="creator-seller-products-count"><?=count($creatorMarketplaceProducts)?> products</span><button type="button" class="creator-seller-edit-button" id="creator-seller-add-product-open">+ Add Product</button></div>
   </div>
   <?php if($creatorSellerProductActionError!==''): ?><div class="creator-seller-product-alert" role="alert"><?=e($creatorSellerProductActionError)?></div><?php endif; ?>
   <?php if(isset($_GET['product_added'])): ?><div class="creator-seller-product-alert success" role="status">Product successfully added to your catalog.</div><?php endif; ?>
   <?php if(isset($_GET['products_deleted'])): ?><div class="creator-seller-product-alert success" role="status"><?=max(0,(int)$_GET['products_deleted'])?> product(s) successfully deleted.</div><?php endif; ?>
   <section class="creator-seller-products-panel">
    <form id="creator-seller-bulk-products" method="post" action="workspace.php?page=my-seller-page&amp;seller_section=my-products">
     <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="creator_delete_marketplace_products">
     <div class="creator-seller-products-controls">
      <label>Filter products<input type="search" id="creator-seller-products-filter" placeholder="Search product details..." aria-label="Search your products"></label>
      <label>Show<select id="creator-seller-products-page-size" aria-label="Products per page"><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></select> entries</label>
     </div>
     <div class="creator-seller-products-pagination"><span id="creator-seller-products-page-info-top" aria-live="polite"></span><div><button type="button" id="creator-seller-products-first-top">First</button><button type="button" id="creator-seller-products-prev-top">Previous</button><span id="creator-seller-products-page-numbers-top"></span><button type="button" id="creator-seller-products-next-top">Next</button><button type="button" id="creator-seller-products-last-top">Last</button></div></div>
     <div class="creator-seller-products-bulkbar"><button type="button" id="creator-seller-products-delete-selected" class="creator-seller-edit-button bulk-delete" disabled aria-disabled="true">Delete Selected</button></div>
     <div class="creator-seller-products-table-wrap">
      <table class="creator-seller-products-table">
       <thead><tr><th class="creator-seller-product-select-cell"><input type="checkbox" id="creator-seller-products-select-all-header" aria-label="Select all products"></th><th>Product Code / Barcode</th><th>Category</th><th>Product Name</th><th>UOM</th><th>Retail Price</th><th>All Taxes / Discounts</th><th>Selling Price</th><th>Status</th><th>Actions</th></tr></thead>
       <tbody id="creator-seller-products-tbody">
       <?php foreach($creatorMarketplaceProducts as $product): ?>
        <tr data-variation="<?=e(trim((string)($product['variation_summary']??''))?:'—')?>" data-search="<?=e(strtolower(implode(' ',[(string)($product['product_code']??''),(string)($product['barcode_value']??''),(string)($product['category_name']??''),(string)($product['subcategory_name']??''),(string)$product['product_name'],(string)($product['brand']??''),(string)($product['model']??''),(string)($product['description']??'') ])))?>">
         <td class="creator-seller-product-select-cell"><input type="checkbox" class="creator-seller-product-select" name="selected_products[]" value="<?=(int)$product['id']?>" aria-label="Select <?=e($product['product_name'])?>"></td>
         <td class="creator-seller-product-code"><strong><?=e((string)($product['product_code']??''))?></strong><?php if(!empty($product['barcode_value'])): ?><small>Barcode: <?=e((string)$product['barcode_value'])?></small><div class="marketplace-barcode-sticker"><svg class="marketplace-generated-barcode marketplace-master-catalog-barcode" data-barcode-value="<?=e((string)$product['barcode_value'])?>" role="img" aria-label="Barcode for <?=e((string)$product['product_name'])?>"></svg></div><?php else: ?><small>Barcode not available</small><?php endif; ?></td>
         <td><?=e((string)($product['category_name']??'Uncategorized'))?><?php if(!empty($product['subcategory_name'])): ?><small><?=e((string)($product['subcategory_name']??''))?></small><?php endif; ?></td>
         <td class="creator-seller-product-name"><?php $sellerProductDisplayPhoto=(string)($product['variation_photo']??'');if($sellerProductDisplayPhoto==='')$sellerProductDisplayPhoto=(string)($product['primary_photo']??$product['photo_path']??'');if($sellerProductDisplayPhoto!==''): ?><img class="creator-seller-product-variation-photo" src="<?=e($sellerProductDisplayPhoto)?>" alt="Variation photo for <?=e((string)$product['product_name'])?>" loading="lazy"><?php endif; ?><span class="creator-seller-product-name-details"><strong><?=e((string)$product['product_name'])?></strong><small>Brand: <?=e(trim((string)($product['brand']??''))?:'—')?></small><small>Model: <?=e(trim((string)($product['model']??''))?:'—')?></small></span></td>
         <td><?=e((string)($product['uom']??'—'))?></td><td>₱<?=number_format((float)($product['retail_price']??0),2)?></td>
         <td class="creator-seller-product-taxes"><small>Value-Added Tax: <?=number_format((float)($product['vat_rate']??0)*100,2)?>%</small><small>Percentage Tax: <?=number_format((float)($product['percentage_tax_rate']??0)*100,2)?>%</small><small>Income Tax: <?=number_format((float)($product['income_tax_rate']??0)*100,2)?>%</small><small>Withholding Tax: <?=number_format((float)($product['withholding_tax_rate']??0)*100,2)?>%</small><small>Other Taxes: <?=number_format((float)($product['other_tax_rate']??0)*100,2)?>%</small><small><b>Discount Type:</b> <?php $dt=(string)($product['discount_type']??'none'); echo e($dt==='percent'?'Percentage (%)':($dt==='fixed'?'Fixed Peso (₱)':'No Discount')); ?></small><small><b>Discount Amount:</b> <?php if($dt==='percent'): ?><?=number_format((float)($product['discount_value']??0),2)?>%<?php elseif($dt==='fixed'): ?>₱<?=number_format((float)($product['discount_value']??0),2)?><?php else: ?>—<?php endif; ?></small></td>
         <td><strong>₱<?=number_format((float)($product['selling_price']??0),2)?></strong></td>
         <td><span class="creator-seller-product-status status-<?=e(strtolower((string)($product['product_status']??'active')))?>"><?=e((string)($product['product_status']??'Active'))?></span></td>
         <td><?php $editMainPhotosStmt=$pdo->prepare('SELECT photo_path FROM marketplace_product_photos WHERE product_id=? ORDER BY sort_order,id');$editMainPhotosStmt->execute([(int)$product['id']]);$editMainPhotos=array_map('strval',$editMainPhotosStmt->fetchAll(PDO::FETCH_COLUMN));if(!$editMainPhotos&&!empty($product['photo_path']))$editMainPhotos[]=(string)$product['photo_path'];$editVariationsStmt=$pdo->prepare('SELECT id,variation_label,attributes_json,photo_path FROM marketplace_product_variations WHERE product_id=? ORDER BY sort_order,id');$editVariationsStmt->execute([(int)$product['id']]);$editVariations=[];foreach($editVariationsStmt->fetchAll(PDO::FETCH_ASSOC) as $v){$attrs=json_decode((string)($v['attributes_json']??''),true);$editVariations[]=['id'=>(int)$v['id'],'label'=>(string)($v['variation_label']??''),'attributes'=>is_array($attrs)?$attrs:[],'photo_path'=>(string)($v['photo_path']??'')];} ?><div class="creator-seller-product-actions"><button type="button" class="creator-seller-product-edit" data-edit-product="<?=e(json_encode(['id'=>(int)$product['id'],'product_name'=>(string)$product['product_name'],'category_id'=>(int)$product['category_id'],'subcategory_id'=>(int)$product['subcategory_id'],'brand'=>(string)($product['brand']??''),'model'=>(string)($product['model']??''),'uom'=>(string)($product['uom']??''),'description'=>(string)($product['description']??''),'retail_price'=>(string)($product['retail_price']??''),'discount_type'=>(string)($product['discount_type']??'none'),'discount_value'=>(string)($product['discount_value']??''),'product_status'=>(string)($product['product_status']??'Active'),'weight'=>(string)($product['weight']??''),'weight_unit'=>(string)($product['weight_unit']??''),'physical_width'=>(string)($product['width']??''),'physical_length'=>(string)($product['length']??''),'physical_dimension_unit'=>(string)($product['dimension_unit']??''),'main_photos'=>$editMainPhotos,'variations'=>$editVariations],JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_TAG))?>">Edit</button><details class="creator-seller-product-view"><summary>View</summary><div><strong><?=e((string)$product['product_name'])?></strong><p><?=e((string)($product['description']??'—'))?></p><p>Product ID: <?=e((string)($product['product_code']??''))?></p><p>Category: <?=e((string)($product['category_name']??'Uncategorized'))?><?php if(!empty($product['subcategory_name'])): ?> / <?=e((string)$product['subcategory_name'])?><?php endif; ?></p><p>Brand: <?=e((string)($product['brand']??'—'))?> · Model: <?=e((string)($product['model']??'—'))?></p><p>UOM: <?=e((string)($product['uom']??'—'))?> · Retail: ₱<?=number_format((float)($product['retail_price']??0),2)?> · Selling: ₱<?=number_format((float)($product['selling_price']??0),2)?></p><p>Available Stock: <?=number_format(max(0,(float)($product['available_stock']??0)),0)?></p></div></details></div></td>
        </tr>
       <?php endforeach; ?>
       </tbody>
      </table>
      <?php if(!$creatorMarketplaceProducts): ?><div class="creator-seller-empty-state creator-seller-no-products"><span aria-hidden="true">✧</span><strong>No products yet</strong><p>Add your first product to your Seller Account catalog.</p></div><?php endif; ?>
     </div>
     <div class="creator-seller-products-pagination"><span id="creator-seller-products-page-info" aria-live="polite"></span><div><button type="button" id="creator-seller-products-first">First</button><button type="button" id="creator-seller-products-prev">Previous</button><span id="creator-seller-products-page-numbers"></span><button type="button" id="creator-seller-products-next">Next</button><button type="button" id="creator-seller-products-last">Last</button></div></div>
    </form>
   </section>
   <style>
#creator-seller-add-product-modal .creator-seller-product-modal{width:min(1040px,96vw);max-height:94vh;overflow:auto}
#creator-seller-add-product-modal .creator-seller-add-form{display:grid;gap:14px}
#creator-seller-add-product-modal .creator-product-section{border:1px solid rgba(255,255,255,.12);border-radius:13px;padding:15px;background:rgba(20,13,18,.45)}
#creator-seller-add-product-modal .creator-product-section h4{margin:0 0 12px;color:#f0cf64;font-size:15px}
#creator-seller-add-product-modal .creator-product-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:11px}
#creator-seller-add-product-modal label{display:grid;gap:5px;font-size:12px;color:#eee}
#creator-seller-add-product-modal input,#creator-seller-add-product-modal select,#creator-seller-add-product-modal textarea{width:100%;min-width:0;box-sizing:border-box}
#creator-seller-add-product-modal .creator-product-variation{border:1px solid rgba(255,255,255,.12);border-radius:10px;padding:12px;margin:10px 0;background:rgba(255,255,255,.035)}
#creator-seller-add-product-modal .creator-product-variation-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;color:#f1d16a;font-weight:800}
#creator-seller-add-product-modal .creator-product-inline{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px}
 #creator-seller-add-product-modal .creator-product-variation .creator-product-diameter{grid-column:1;grid-row:3}
 #creator-seller-add-product-modal .creator-product-variation .creator-product-diameter-unit{grid-column:2;grid-row:3}
 #creator-seller-add-product-modal .creator-product-variation .creator-product-others{grid-column:3;grid-row:3}
 #creator-seller-add-product-modal .creator-product-variation .creator-product-photo-field{grid-column:4;grid-row:3;align-self:start}
 #creator-seller-add-product-modal .creator-product-variation .creator-product-photo-field input[type=file]{max-width:100%;min-width:0}
 #creator-seller-add-product-modal .creator-product-variation .creator-product-photo-field .creator-product-variation-current-photo{margin-top:7px}
 #creator-seller-add-product-modal .creator-product-variation .creator-product-variation-current-photo{grid-column:4;grid-row:4;align-self:start;margin-top:0}
#creator-seller-add-product-modal .creator-product-add-row{margin-top:10px}
#creator-seller-add-product-modal .creator-product-hint{font-size:11px;color:#c6b9c0}
#creator-seller-add-product-modal .creator-product-success-values{color:#f4d34f;font-weight:900}
 #creator-seller-add-product-modal #creator-product-selling{background:#514a4e!important;border-color:#686064!important;color:#e4dce0!important;opacity:1;cursor:not-allowed}
 #creator-seller-add-product-modal .creator-product-dimensions{grid-column:1/-1;display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:9px;padding:10px;border:1px solid rgba(255,255,255,.09);border-radius:8px;background:rgba(0,0,0,.12)}
 #creator-seller-add-product-modal .creator-product-dimensions strong{grid-column:1/-1;color:#f0cf64;font-size:12px}
 @media(max-width:760px){#creator-seller-add-product-modal .creator-product-dimensions{grid-template-columns:1fr 1fr}}
#creator-seller-add-product-modal .creator-product-tab-title{font-weight:800;color:#e5bd55;margin-bottom:8px}
@media(max-width:760px){#creator-seller-add-product-modal .creator-product-grid{grid-template-columns:1fr 1fr}#creator-seller-add-product-modal .creator-product-inline{grid-template-columns:1fr 1fr}}
@media(max-width:480px){#creator-seller-add-product-modal .creator-product-grid,#creator-seller-add-product-modal .creator-product-inline{grid-template-columns:1fr}}
</style>
<div class="creator-seller-product-modal-overlay" id="creator-seller-add-product-modal" hidden><section class="creator-seller-product-modal" role="dialog" aria-modal="true" aria-labelledby="creator-seller-add-product-title">
<div class="creator-seller-product-modal-head"><div><span class="eyebrow">Master Catalog</span><h3 id="creator-seller-add-product-title">Add Product</h3></div></div>
<form method="post" enctype="multipart/form-data" action="workspace.php?page=my-seller-page&amp;seller_section=my-products" class="creator-seller-add-form" id="creator-seller-add-product-form" novalidate>
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="creator_add_marketplace_product"><input type="hidden" name="product_id" id="creator-product-edit-id" value="">
<section class="creator-product-section"><h4>A. Product Information</h4><div class="creator-product-grid">
<label>Product Name *<input name="product_name" required maxlength="220"></label>
<label>Category *<select name="category_id" id="creator-product-category" required><option value="">Select Category</option><?php foreach($creatorMarketplaceCategories as $category): if(!empty($category['parent_id']))continue; ?><option value="<?=(int)$category['id']?>"><?=e($category['name'])?></option><?php endforeach; ?></select></label>
<label>Subcategory *<select name="subcategory_id" id="creator-product-subcategory" required disabled><option value="">Select a category first</option></select></label>
<label>Brand *<input name="brand" required maxlength="140"></label><label>Model *<input name="model" required maxlength="140"></label>
<label>UOM *<select name="uom" required><option value="">Select Unit of Measurement</option><option>Each</option><option>Pair</option><option>Set</option><option>Piece</option><option>Unit</option><option>Box</option><option>Pack</option><option>Packet</option><option>Bag</option><option>Bottle</option><option>Can</option><option>Jar</option><option>Tube</option><option>Roll</option><option>Ream</option><option>Sheet</option><option>Dozen</option><option>Gross</option><option>Carton</option><option>Case</option><option>Pallet</option><option>Bundle</option><option>Bale</option><option>Meter</option><option>Centimeter</option><option>Millimeter</option><option>Kilometer</option><option>Inch</option><option>Foot</option><option>Yard</option><option>Mile</option><option>Square Meter</option><option>Square Foot</option><option>Square Inch</option><option>Cubic Meter</option><option>Cubic Centimeter</option><option>Liter</option><option>Milliliter</option><option>Gallon</option><option>Quart</option><option>Pint</option><option>Cup</option><option>Fluid Ounce</option><option>Kilogram</option><option>Gram</option><option>Milligram</option><option>Metric Ton</option><option>Pound</option><option>Ounce</option><option>Stone</option><option>Carat</option><option>Bar</option><option>Board Foot</option><option>Linear Meter</option><option>Square Yard</option><option>Cubic Foot</option><option>Cubic Inch</option><option>Hectare</option><option>Acre</option><option>Hour</option><option>Day</option><option>Week</option><option>Month</option><option>Year</option><option>Minute</option><option>Second</option><option>Service</option><option>Job</option><option>Session</option><option>Subscription</option><option>License</option><option>User</option><option>Seat</option><option>Page</option><option>Word</option><option>Character</option><option>Download</option><option>Visit</option><option>Trip</option><option>Ride</option><option>Meal</option><option>Serving</option><option>Portion</option><option>Tray</option><option>Sachet</option><option>Stick</option><option>Strip</option><option>Pad</option><option>Pair Set</option><option>Kit</option><option>Assembly</option><option>Installation</option><option>Maintenance</option><option>Repair</option><option>Consultation</option><option>Project</option><option>Lot</option><option>Batch</option><option>Vial</option><option>Ampoule</option><option>Syringe</option><option>Tablet</option><option>Capsule</option><option>Dose</option><option>Pouch</option><option>Sack</option><option>Drum</option><option>Bucket</option><option>Tray Pack</option><option>Sleeve</option><option>Spool</option><option>Coil</option><option>Length</option><option>Panel</option><option>Board</option><option>Tile</option><option>Brick</option><option>Block</option><option>Sheet Set</option><option>Unit Pack</option></select></label></div>
<label style="margin-top:10px">Description *<textarea name="description" rows="3" required></textarea></label></section>
<section class="creator-product-section"><h4>B. Product Variations</h4><div id="creator-product-existing-variations" class="creator-product-photo-preview"></div><div id="creator-product-variation-rows"></div><button class="btn light creator-product-add-row" type="button" id="creator-product-add-variation">+ Add Row</button><p class="creator-product-hint">Each variation is saved as its own row. Every variation row must include its own photo. Files are stored in the Product's Variation Photos folder.</p></section>
<section class="creator-product-section"><h4>C. Pricing and Discounts</h4><div class="creator-product-grid">
<label>Retail Price (₱) *<input name="retail_price" id="creator-product-retail" type="text" inputmode="decimal" autocomplete="off" placeholder="Enter Retail Price" required></label>
<label>Discount Type<select name="discount_type" id="creator-product-discount-type"><option value="none">No Discount</option><option value="fixed">Fixed Peso (₱)</option><option value="percentage">Percentage (%)</option></select></label>
<label>Discount Value<input name="discount_value" id="creator-product-discount-value" type="text" inputmode="decimal" autocomplete="off" placeholder="Enter discount value" disabled></label>
<label>Selling Price (₱)<input id="creator-product-selling" value="" placeholder="Automatically calculated" readonly aria-readonly="true"></label>
<label>Status<select name="product_status"><option>Active</option><option>Discontinued</option><option>Draft</option></select></label>
</div><p class="creator-product-hint">Selling Price = Retail Price − Discount. Percentage discounts are calculated from Retail Price.</p></section>
<section class="creator-product-section"><h4>D. Physical and Tracking Attributes</h4><div class="creator-product-grid">
<label>Weight<input name="weight" type="text" inputmode="decimal" placeholder="Enter weight"></label>
<label>Weight Unit<select name="weight_unit"><option>Microgram (µg)</option><option>Milligram (mg)</option><option>Gram (g)</option><option>Kilogram (kg)</option><option>Metric Tonne (t)</option><option>Ounce (oz)</option><option>Pound (lb)</option><option>Stone (st)</option><option>US Ton</option><option>Long Ton</option><option>Short Ton</option><option>Carat (ct)</option><option>Grain (gr)</option><option>Dram (dr)</option><option>Troy Ounce</option><option>Troy Pound</option><option>Quintal</option><option>Slug</option><option>Atomic Mass Unit</option><option>Pennyweight</option><option>Momme</option><option>Baht</option><option>Tael</option><option>Newton</option><option>Kilonewton</option><option>Jin</option><option>Catty</option><option>Picul</option><option>Arroba</option><option>Hundredweight</option></select></label>
<label>Width<input name="physical_width" type="text" inputmode="decimal" placeholder="Enter width"></label><label>Length<input name="physical_length" type="text" inputmode="decimal" placeholder="Enter length"></label>
<label>Dimension Unit<select name="physical_dimension_unit"><option>Millimeter (mm)</option><option>Centimeter (cm)</option><option>Meter (m)</option><option>Kilometer (km)</option><option>Micrometer (µm)</option><option>Nanometer (nm)</option><option>Inch (in)</option><option>Foot (ft)</option><option>Yard (yd)</option><option>Mile (mi)</option><option>Nautical Mile</option><option>Mils</option><option>Point (pt)</option><option>Pica (pc)</option><option>Fathom</option><option>Rod</option><option>Chain</option><option>Furlong</option><option>Astronomical Unit</option><option>Light Year</option><option>Parsec</option><option>Angstrom</option><option>Decimeter</option><option>Hectometer</option><option>Megameter</option><option>Survey Foot</option><option>US Survey Inch</option><option>US Survey Yard</option><option>US Survey Mile</option><option>Cable Length</option></select></label>
</div></section>
<section class="creator-product-section"><h4>E. Photos</h4><label>Main Product Photos * (1 to 5 files, each under 5 MB)<input type="file" name="main_photos[]" accept=".jpg,.jpeg,.webp,.png,.avif,image/jpeg,image/webp,image/png,image/avif" multiple required id="creator-product-main-photos"></label><input type="hidden" name="removed_main_photos" id="creator-product-removed-main-photos" value=""><div id="creator-product-photo-count-hint" class="creator-product-photo-count"></div><div id="creator-product-main-photo-preview" class="creator-product-photo-preview" aria-live="polite"></div></section>
<div class="creator-seller-product-modal-actions"><button type="button" class="btn light" id="creator-seller-add-product-cancel">Cancel</button><button type="submit" class="btn" id="creator-seller-add-product-submit">Add Product</button></div>
</form></section></div>
<div class="creator-seller-product-modal-overlay" id="creator-product-photo-limit-modal" hidden><section class="creator-seller-product-modal creator-seller-delete-modal creator-product-error-modal" role="alertdialog" aria-modal="true" aria-labelledby="creator-product-photo-limit-title"><div class="creator-product-error-icon" aria-hidden="true">!</div><h3 id="creator-product-photo-limit-title">Photo Upload Limit Reached</h3><p id="creator-product-photo-limit-message">Upload up to 5 New Photo(s), based on the available spaces among the 5 Main Photos. Each photo must be no larger than 5 MB.</p><div class="creator-seller-product-modal-actions"><button type="button" class="btn" id="creator-product-photo-limit-ok">OK</button></div></section></div>
<div class="marketplace-category-delete-success-overlay creator-seller-product-success-overlay" id="creator-seller-product-success-modal" hidden><section class="marketplace-category-delete-success-card marketplace-product-created-card" role="dialog" aria-modal="true" aria-labelledby="creator-product-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="creator-product-success-title">Add Product Successful</h2><p>You have successfully added a new product.</p><div class="marketplace-product-created-details"><p>Product Name: <strong class="marketplace-product-name-highlight"><?=e((string)($creatorSellerProductAddedSuccess['product_name']??''))?></strong></p><p>Product Code: <strong class="marketplace-product-id-highlight"><?=e((string)($creatorSellerProductAddedSuccess['product_id']??''))?></strong></p><p>Barcode: <strong class="marketplace-product-id-highlight"><?=e((string)($creatorSellerProductAddedSuccess['barcode']??''))?></strong></p><svg class="marketplace-generated-barcode" data-barcode-value="<?=e((string)($creatorSellerProductAddedSuccess['barcode']??''))?>" role="img" aria-label="Barcode for <?=e((string)($creatorSellerProductAddedSuccess['product_name']??''))?>"></svg><p class="marketplace-product-barcode-caption">Barcode for <?=e((string)($creatorSellerProductAddedSuccess['product_name']??''))?></p><p>Brand/Model: <strong class="marketplace-product-brand-model-highlight"><?=e((string)($creatorSellerProductAddedSuccess['brand']??''))?></strong> / <strong class="marketplace-product-brand-model-highlight"><?=e((string)($creatorSellerProductAddedSuccess['model']??''))?></strong></p></div><a class="marketplace-category-delete-success-ok" href="workspace.php?page=my-seller-page&amp;seller_section=my-products">OK</a></section></div>

   <?php if($creatorSellerProductUpdatedSuccess!==''): ?><div class="creator-seller-product-modal-overlay" id="creator-seller-product-updated-modal"><section class="creator-seller-product-modal creator-seller-delete-modal" role="dialog" aria-modal="true"><div class="creator-seller-delete-success-icon" aria-hidden="true">✓</div><h3>Product Updated Successfully!</h3><p><?=e($creatorSellerProductUpdatedSuccess)?></p><div class="creator-seller-product-modal-actions"><a class="btn" href="workspace.php?page=my-seller-page&amp;seller_section=my-products">OK</a></div></section></div><?php endif; ?>
   <div class="creator-seller-product-modal-overlay creator-seller-delete-confirm-overlay" id="creator-seller-delete-confirm-modal" hidden><section class="creator-seller-product-modal creator-seller-delete-modal" role="dialog" aria-modal="true" aria-labelledby="creator-seller-delete-title"><div class="creator-seller-delete-notice-icon" aria-hidden="true">×</div><h3 id="creator-seller-delete-title">Delete Confirmation Notice!</h3><p id="creator-seller-delete-question">Are you sure you want to delete the selected products?</p><div class="creator-seller-delete-preview-list" id="creator-seller-delete-preview-list"></div><div class="creator-seller-product-modal-actions"><button type="button" class="btn light" id="creator-seller-delete-cancel">Cancel</button><button type="button" class="btn bulk-delete" id="creator-seller-delete-confirm">Delete</button></div></section></div>
   <?php if($creatorSellerProductsDeletedSuccess): ?><div class="creator-seller-product-modal-overlay creator-seller-delete-success-overlay" id="creator-seller-delete-success-modal"><section class="creator-seller-product-modal creator-seller-delete-success-modal" role="dialog" aria-modal="true" aria-labelledby="creator-seller-delete-success-title"><div class="creator-seller-delete-success-icon" aria-hidden="true">✓</div><h3 id="creator-seller-delete-success-title"><?=count($creatorSellerProductsDeletedSuccess)===1?'Delete Product Successful!':'Delete Products Successful!'?></h3><?php if(count($creatorSellerProductsDeletedSuccess)===1): $deleted=$creatorSellerProductsDeletedSuccess[0]; ?><p>The product <strong class="creator-seller-delete-highlight"><?=e($deleted['product_name'])?></strong> with product ID/Barcode <strong class="creator-seller-delete-highlight"><?=e($deleted['product_id_barcode'])?></strong> and variation of <strong class="creator-seller-delete-highlight"><?=e($deleted['variation'])?></strong> has been successfully deleted.</p><?php else: ?><p>The following products have been successfully deleted:</p><ol class="creator-seller-delete-preview-list"><?php foreach($creatorSellerProductsDeletedSuccess as $deleted): ?><li>Product Name: <strong class="creator-seller-delete-highlight"><?=e($deleted['product_name'])?></strong> / Product ID/Barcode: <strong class="creator-seller-delete-highlight"><?=e($deleted['product_id_barcode'])?></strong> / Variation: <strong class="creator-seller-delete-highlight"><?=e($deleted['variation'])?></strong></li><?php endforeach; ?></ol><?php endif; ?><a class="marketplace-category-delete-success-ok" href="workspace.php?page=my-seller-page&amp;seller_section=my-products">OK</a></section></div><?php endif; ?>
   <?php else: $sellerSectionInfo=$sellerSections[$sellerSection]; ?>
   <div class="creator-seller-content-heading"><div><div class="eyebrow"><?=e($sellerSectionInfo['group'])?></div><h3><?=e($sellerSectionInfo['label'])?></h3><p class="muted"><?=e($sellerSectionInfo['description'])?></p></div></div>
   <div class="creator-seller-empty-state"><span aria-hidden="true">✧</span><strong><?=e($sellerSectionInfo['label'])?></strong><p>This section is ready in your Seller workspace. Its management tools and records can be added here.</p></div>
   <?php endif; ?>
  </div>
 </div>
</section>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
(function(){
 document.querySelectorAll(".creator-seller-products-table .marketplace-generated-barcode, #creator-seller-product-success-modal .marketplace-generated-barcode").forEach(function(svg){
  const value=String(svg.getAttribute("data-barcode-value")||"").trim();if(!value)return;
  if(window.JsBarcode){try{window.JsBarcode(svg,value,{format:"CODE128",displayValue:false,height:26,width:1.45,margin:2,lineColor:"#111111",background:"#ffffff"});}catch(error){const fallback=document.createElement("small");fallback.className="marketplace-barcode-render-error";fallback.textContent=value;svg.replaceWith(fallback);}}
  else{const fallback=document.createElement("small");fallback.className="marketplace-barcode-render-error";fallback.textContent=value;svg.replaceWith(fallback);}
 });
 const addModal=document.getElementById('creator-seller-add-product-modal');
 const deleteModal=document.getElementById('creator-seller-delete-confirm-modal');
 const bulkForm=document.getElementById('creator-seller-bulk-products');
 const openAdd=()=>{if(addModal){addModal.hidden=false;addModal.querySelector('input[name="product_name"]')?.focus();}};
 const productForm=document.getElementById('creator-seller-add-product-form');
 const productEditId=document.getElementById('creator-product-edit-id');
 const productTitle=document.getElementById('creator-seller-add-product-title');
 const productSubmit=document.getElementById('creator-seller-add-product-submit');
 const mainPhotoField=document.getElementById('creator-product-main-photos');
 let existingMainPaths=[],removedMainPaths=[];let addVariation=()=>{};const renderExistingMainPhoto=path=>{const holder=document.getElementById('creator-product-main-photo-preview');if(!holder)return;const card=document.createElement('div');card.className='creator-product-photo-thumb is-existing';const img=document.createElement('img');img.src=path;img.alt='Current main product photo';const name=document.createElement('span');name.textContent=path.split('/').pop();const x=document.createElement('button');x.type='button';x.className='creator-product-photo-remove';x.textContent='×';x.onclick=()=>{removedMainPaths.push(path);document.getElementById('creator-product-removed-main-photos').value=removedMainPaths.join('|');card.remove();updatePhotoCount();};card.append(img,name,x);holder.append(card);};const updatePhotoCount=()=>{const hint=document.getElementById('creator-product-photo-count-hint');const count=existingMainPaths.filter(p=>!removedMainPaths.includes(p)).length;if(hint){const isEdit=document.querySelector('#creator-seller-add-product-form input[name="action"]')?.value==='creator_update_marketplace_product';hint.textContent=isEdit?count+' current photo(s) retained. '+(5-count)+' new photo(s) available.':'';}};const renderExistingVariations=list=>{const holder=document.getElementById('creator-product-existing-variations');const rows=document.getElementById('creator-product-variation-rows');if(holder)holder.innerHTML='';if(!rows)return;rows.innerHTML='';if(!list.length){if(holder)holder.textContent='No saved variations for this product.';return;}list.forEach(variation=>addVariation(variation));};
 const openEdit=(button)=>{let data={};try{data=JSON.parse(button.getAttribute('data-edit-product')||'{}');}catch(e){console.error('Unable to read product details for editing.',e);return;}if(!addModal||!productForm){console.error('Edit Product form or modal is missing.');return;}existingMainPaths=Array.isArray(data.main_photos)?data.main_photos.slice():[];removedMainPaths=[];
  if(!addModal||!productForm)return;
  productForm.reset();const rows=document.getElementById('creator-product-variation-rows');if(rows)rows.innerHTML='';
  Object.entries(data).forEach(([key,value])=>{const field=productForm.elements.namedItem(key);if(field&&key!=='id')field.value=value??'';});
  if(productEditId)productEditId.value=String(data.id||'');['creator-product-retail','creator-product-discount-value'].forEach(id=>document.getElementById(id)?.dispatchEvent(new Event('blur')));['weight','physical_length','physical_width'].forEach(name=>productForm.elements.namedItem(name)?.dispatchEvent(new Event('blur')));
  const category=document.getElementById('creator-product-category'),subcategory=document.getElementById('creator-product-subcategory');
  if(category){category.value=String(data.category_id||'');category.dispatchEvent(new Event('change'));if(subcategory)subcategory.value=String(data.subcategory_id||'');}
  if(mainPhotoField){mainPhotoField.required=false;mainPhotoField.value='';}
  const preview=document.getElementById('creator-product-main-photo-preview');if(preview){preview.innerHTML='';existingMainPaths.forEach(renderExistingMainPhoto);}document.getElementById('creator-product-removed-main-photos').value='';renderExistingVariations(data.variations||[]);updatePhotoCount();
  if(productTitle)productTitle.textContent='Edit Product';if(productSubmit)productSubmit.textContent='Save Changes';
  const action=productForm.querySelector('input[name="action"]');if(action)action.value='creator_update_marketplace_product';updatePhotoCount();
  addModal.hidden=false;addModal.removeAttribute('hidden');addModal.style.display='grid';addModal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';addModal.querySelector('input[name="product_name"]')?.focus();
 };
 document.addEventListener('click',event=>{const target=event.target instanceof Element?event.target:null;const button=target?.closest('button[data-edit-product]');if(!button)return;event.preventDefault();event.stopPropagation();openEdit(button);},true);
 if(productForm){
  const category=document.getElementById('creator-product-category'),subcategory=document.getElementById('creator-product-subcategory');
  const categoryTree=<?=json_encode(array_values(array_map(static fn($c)=>['id'=>(int)$c['id'],'parent_id'=>(int)($c['parent_id']??0),'name'=>(string)$c['name']],$creatorMarketplaceCategories)),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
  category?.addEventListener('change',()=>{const id=Number(category.value||0),children=categoryTree.filter(item=>item.parent_id===id);subcategory.innerHTML='<option value="">Select Subcategory</option>';children.forEach(item=>{const o=document.createElement('option');o.value=String(item.id);o.textContent=item.name;subcategory.append(o);});subcategory.disabled=!children.length;if(!children.length)subcategory.innerHTML='<option value="">No subcategories available</option>';});
  const retail=document.getElementById('creator-product-retail'),discountType=document.getElementById('creator-product-discount-type'),discountValue=document.getElementById('creator-product-discount-value'),selling=document.getElementById('creator-product-selling');
  ['weight','physical_length','physical_width'].forEach(name=>{const field=productForm.elements.namedItem(name);if(field){field.addEventListener('focus',()=>field.value=cleanNumeric(field.value));field.addEventListener('input',()=>field.value=groupedLive(field.value));field.addEventListener('blur',()=>{if(field.value.trim())field.value=formatMoney(field.value);});}});
  const money=value=>Math.max(0,Number(String(value??'').replace(/[,％%]/g,'').replace(/[^0-9.]/g,''))||0);
  const formatMoney=value=>money(value).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  const cleanNumeric=value=>{let v=String(value??'').replace(/[,％%]/g,'').replace(/[^0-9.]/g,'');const parts=v.split('.');if(parts.length>2)v=parts.shift()+'.'+parts.join('');const p=v.split('.');if(p[1]?.length>2)v=p[0]+'.'+p[1].slice(0,2);return v;};
  const groupedLive=value=>{const v=cleanNumeric(value);if(!v)return '';const parts=v.split('.');parts[0]=parts[0].replace(/\B(?=(\d{3})+(?!\d))/g,',');return parts.join('.');};
  let previousDiscountType=discountType.value;
  const calculate=()=>{const hasRetail=retail.value.trim()!=='';const base=money(retail.value),d=money(discountValue.value),type=discountType.value;const amount=type==='percentage'?base*d/100:(type==='fixed'?d:0);selling.value=hasRetail?formatMoney(Math.max(0,base-amount)):'';discountValue.max=type==='percentage'?'100':(type==='fixed'&&hasRetail?String(base):'');discountValue.disabled=type==='none';discountValue.placeholder=type==='percentage'?'Enter percentage (0–100)':(type==='fixed'?'Enter amount (₱)':'No discount selected');if(type==='none')discountValue.value='';};
  retail?.addEventListener('focus',()=>{retail.value=cleanNumeric(retail.value);});
  retail?.addEventListener('input',()=>{retail.value=groupedLive(retail.value);calculate();});
  retail?.addEventListener('blur',()=>{if(retail.value.trim()!=='')retail.value=formatMoney(retail.value);calculate();});
  discountValue?.addEventListener('focus',()=>{discountValue.value=cleanNumeric(discountValue.value);});
  discountValue?.addEventListener('input',()=>{const raw=cleanNumeric(discountValue.value);discountValue.value=discountType.value==='percentage'?(raw===''?'':raw+'%'):groupedLive(raw);calculate();});
  discountValue?.addEventListener('blur',()=>{if(discountValue.value.trim()!==''){discountValue.value=discountType.value==='percentage'?(money(discountValue.value)+'%'):formatMoney(discountValue.value);}calculate();});
  discountType?.addEventListener('change',()=>{const nextType=discountType.value,base=money(retail.value),current=money(discountValue.value);if(previousDiscountType==='fixed'&&nextType==='percentage'&&base>0&&discountValue.value.trim()!=='')discountValue.value=Math.min(100,current/base*100)+'%';else if(previousDiscountType==='percentage'&&nextType==='fixed'&&base>0&&discountValue.value.trim()!=='')discountValue.value=formatMoney(base*current/100);else if(nextType==='none')discountValue.value='';previousDiscountType=nextType;calculate();});calculate();
   const rows=document.getElementById('creator-product-variation-rows'),addRow=document.getElementById('creator-product-add-variation');
  const colors=["Black","White","Red","Crimson","Maroon","Burgundy","Scarlet","Orange","Coral","Peach","Yellow","Gold","Amber","Lime","Green","Emerald","Olive","Mint","Teal","Turquoise","Cyan","Aqua","Sky Blue","Light Blue","Blue","Navy","Royal Blue","Indigo","Violet","Purple","Lavender","Magenta","Pink","Hot Pink","Rose","Brown","Chocolate","Tan","Beige","Cream","Ivory","Gray","Grey","Silver","Charcoal","Slate","Copper","Bronze","Multicolor","Clear","Transparent","Off White","Nude","Khaki","Mustard","Rust","Terracotta","Sage","Forest Green","Hunter Green","Sea Green","Aqua Blue","Baby Blue","Powder Blue","Denim","Midnight Blue","Periwinkle","Lilac","Plum","Orchid","Fuchsia","Salmon","Dusty Rose","Blush","Mauve","Taupe","Camel","Caramel","Coffee","Mocha","Espresso","Sand","Stone","Ash","Graphite","Gunmetal","Rose Gold","Champagne","Pearl","Opal","Neon Green","Neon Yellow","Neon Pink","Neon Orange","Rainbow","Patterned","Floral","Camo","Other"],sizes=["XXXS","XXS","XS","S","M","L","XL","XXL","XXXL","4XL","5XL","6XL","7XL","8XL","One Size","Petite XS","Petite S","Petite M","Petite L","Tall S","Tall M","Tall L","US 0 / EU 30 / Asian XS","US 2 / EU 32 / Asian XS","US 4 / EU 34 / Asian S","US 6 / EU 36 / Asian M","US 8 / EU 38 / Asian L","US 10 / EU 40 / Asian XL","US 12 / EU 42 / Asian XXL","US 14 / EU 44 / Asian 3XL","US 16 / EU 46 / Asian 4XL","US 18 / EU 48 / Asian 5XL","US 20 / EU 50 / Asian 6XL","US 22 / EU 52 / Asian 7XL","US 24 / EU 54 / Asian 8XL","US 26 / EU 56 / Asian 9XL","US 28 / EU 58 / Asian 10XL","US 30 / EU 60 / Asian 11XL","US 32 / EU 62 / Asian 12XL","US 34 / EU 64 / Asian 13XL","US 36 / EU 66 / Asian 14XL","US 38 / EU 68 / Asian 15XL","US 40 / EU 70 / Asian 16XL","US 42 / EU 72 / Asian 17XL","US 44 / EU 74 / Asian 18XL","US 46 / EU 76 / Asian 19XL","US 48 / EU 78 / Asian 20XL","US Shoe 5 / EU 35 / Asian 22.5 cm","US Shoe 6 / EU 36 / Asian 23 cm","US Shoe 7 / EU 37 / Asian 23.5 cm","US Shoe 8 / EU 38 / Asian 24 cm","US Shoe 9 / EU 39 / Asian 24.5 cm","US Shoe 10 / EU 40 / Asian 25 cm","US Shoe 11 / EU 41 / Asian 25.5 cm","US Shoe 12 / EU 42 / Asian 26 cm","US Shoe 13 / EU 43 / Asian 26.5 cm","US Shoe 14 / EU 44 / Asian 27 cm","US Shoe 15 / EU 45 / Asian 27.5 cm","US Shoe 16 / EU 46 / Asian 28 cm","US Shoe 17 / EU 47 / Asian 28.5 cm","US Shoe 18 / EU 48 / Asian 29 cm","US Shoe 19 / EU 49 / Asian 29.5 cm","US Shoe 20 / EU 50 / Asian 30 cm"],storages=["1 GB","2 GB","3 GB","4 GB","5 GB","6 GB","7 GB","8 GB","9 GB","10 GB","11 GB","12 GB","13 GB","14 GB","15 GB","16 GB","17 GB","18 GB","19 GB","20 GB","21 GB","22 GB","23 GB","24 GB","25 GB","26 GB","27 GB","28 GB","29 GB","30 GB","31 GB","32 GB","33 GB","34 GB","35 GB","36 GB","37 GB","38 GB","39 GB","40 GB","41 GB","42 GB","43 GB","44 GB","45 GB","46 GB","47 GB","48 GB","49 GB","50 GB","51 GB","52 GB","53 GB","54 GB","55 GB","56 GB","57 GB","58 GB","59 GB","60 GB","61 GB","62 GB","63 GB","64 GB","1 TB","2 TB","3 TB","4 TB","5 TB","6 TB","7 TB","8 TB","9 TB","10 TB","11 TB","12 TB","13 TB","14 TB","15 TB","16 TB","17 TB","18 TB","19 TB","20 TB","21 TB","22 TB","23 TB","24 TB","25 TB","26 TB","27 TB","28 TB","29 TB","30 TB","31 TB","32 TB","33 TB","34 TB","35 TB","36 TB","37 TB","38 TB","39 TB","40 TB","41 TB","42 TB","43 TB","44 TB","45 TB","46 TB","47 TB","48 TB","49 TB","50 TB","51 TB","52 TB","53 TB","54 TB","55 TB","56 TB","57 TB","58 TB","59 TB","60 TB","61 TB","62 TB","63 TB","64 TB"];
  const makeSelect=(name,items,placeholder)=>'<label>'+placeholder+'<select name="'+name+'"><option value="">'+placeholder+'</option>'+items.map(v=>'<option>'+String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;')+'</option>').join('')+'</select></label>';
  addVariation=(existingVariation=null)=>{const index=rows.children.length,card=document.createElement('div');card.className='creator-product-variation';card.innerHTML='<input type="hidden" name="variations['+index+'][variation_id]" value="'+String(existingVariation?.id||'')+'"><div class="creator-product-variation-head"><span>Variation '+(index+1)+'</span><button type="button" class="btn light creator-product-remove-variation">Remove Row</button></div><div class="creator-product-inline">'+makeSelect('variations['+index+'][color]',colors,'Color')+makeSelect('variations['+index+'][size]',sizes,'Size')+makeSelect('variations['+index+'][storage]',storages,'Storage')+'<label>Type<input name="variations['+index+'][type]" maxlength="120"></label><div class="creator-product-dimensions"><strong>Dimensions</strong><label>Length<input type="number" min="0" step=".001" name="variations['+index+'][length]" placeholder="Length"></label>'+makeSelect('variations['+index+'][length_unit]',['mm','cm','m','km','in','ft','yd'],'Length Unit')+'<label>Width<input type="number" min="0" step=".001" name="variations['+index+'][width]" placeholder="Width"></label>'+makeSelect('variations['+index+'][width_unit]',['mm','cm','m','km','in','ft','yd'],'Width Unit')+'<label>Height<input type="number" min="0" step=".001" name="variations['+index+'][height]" placeholder="Height"></label>'+makeSelect('variations['+index+'][height_unit]',['mm','cm','m','km','in','ft','yd'],'Height Unit')+'</div>'+'<label class="creator-product-diameter">Diameter<input type="number" min="0" step=".001" name="variations['+index+'][diameter]"></label>'+makeSelect('variations['+index+'][diameter_unit]',['mm','cm','m','km','in','ft','yd'],'Diameter Unit').replace('<label>','<label class="creator-product-diameter-unit">')+'<label class="creator-product-others">Others<input name="variations['+index+'][others]" maxlength="180"></label><label class="creator-product-photo-field">Variation Photo<input type="file" name="variation_photos['+index+']" accept=".jpg,.jpeg,.webp,.png,.avif,image/jpeg,image/webp,image/png,image/avif"></label></div>';card.querySelector('.creator-product-remove-variation').addEventListener('click',()=>{card.remove();Array.from(rows.children).forEach((el,i)=>{el.querySelector('.creator-product-variation-head span').textContent='Variation '+(i+1);});});rows.append(card);
   if(existingVariation){const attrs=existingVariation.attributes||{};card.dataset.variationId=String(existingVariation.id||'');card.querySelectorAll('[name^="variations["]').forEach(field=>{const match=field.name.match(/\[([^\]]+)\]$/);if(!match)return;const key=match[1];if(Object.prototype.hasOwnProperty.call(attrs,key))field.value=attrs[key]??'';});const photoField=card.querySelector('input[type="file"][name^="variation_photos"]');if(photoField&&existingVariation.photo_path){const preview=document.createElement('div');preview.className='creator-product-variation-current-photo';const image=document.createElement('img');image.src=existingVariation.photo_path;image.alt='Current variation photo';const caption=document.createElement('span');caption.textContent='Current variation photo';preview.append(image,caption);photoField.closest('label')?.insertAdjacentElement('afterend',preview);}}
  };
  addRow?.addEventListener('click',()=>addVariation());
  const mainPhotoInput=document.getElementById('creator-product-main-photos'),mainPhotoPreview=document.getElementById('creator-product-main-photo-preview');
  let mainPhotoObjectUrls=[];const editing=()=>productForm.querySelector('input[name="action"]')?.value==='creator_update_marketplace_product';const keptCount=()=>existingMainPaths.filter(p=>!removedMainPaths.includes(p)).length;
  const clearMainPhotoPreviews=()=>{mainPhotoObjectUrls.forEach(url=>URL.revokeObjectURL(url));mainPhotoObjectUrls=[];if(mainPhotoPreview)mainPhotoPreview.querySelectorAll('.is-new,p.creator-product-photo-status').forEach(el=>el.remove());};
  const photoLimitModal=document.getElementById('creator-product-photo-limit-modal');
  const showPhotoLimitModal=available=>{if(photoLimitModal){const message=document.getElementById('creator-product-photo-limit-message');if(message)message.textContent='Upload up to '+available+' New Photo(s), based on the available spaces among the 5 Main Photos. Each photo must be no larger than 5 MB.';photoLimitModal.hidden=false;document.getElementById('creator-product-photo-limit-ok')?.focus();}};
  document.getElementById('creator-product-photo-limit-ok')?.addEventListener('click',()=>{if(photoLimitModal)photoLimitModal.hidden=true;if(mainPhotoInput){mainPhotoInput.value='';mainPhotoInput.setCustomValidity('');}clearMainPhotoPreviews();});
  mainPhotoInput?.addEventListener('change',event=>{const files=Array.from(event.target.files||[]);clearMainPhotoPreviews();const available=editing()?(files.length?5:Math.max(0,5-keptCount())):5;if(files.length>available){event.target.setCustomValidity('');mainPhotoInput.value='';showPhotoLimitModal(available);return;}let error='';if(!editing()&&files.length<1)error='Please select at least 1 photo.';else if(files.some(file=>file.size>5*1024*1024))error='Each photo must be no larger than 5 MB.';
    files.forEach((file,index)=>{if(!file.type.startsWith('image/'))return;const url=URL.createObjectURL(file);mainPhotoObjectUrls.push(url);const card=document.createElement('div');card.className='creator-product-photo-thumb is-new';const img=document.createElement('img');img.src=url;img.alt='New product photo '+(index+1);const caption=document.createElement('span');caption.textContent=file.name;const x=document.createElement('button');x.type='button';x.className='creator-product-photo-remove';x.textContent='×';x.onclick=()=>{const dt=new DataTransfer();Array.from(mainPhotoInput.files).forEach(f=>{if(f!==file)dt.items.add(f);});mainPhotoInput.files=dt.files;URL.revokeObjectURL(url);card.remove();};card.append(img,caption,x);mainPhotoPreview?.append(card);});if(mainPhotoPreview&&files.length){const status=document.createElement('p');status.className='creator-product-photo-status';status.textContent=error||files.length+' new photo(s) selected';mainPhotoPreview.prepend(status);}event.target.setCustomValidity(error);updatePhotoCount();
  });
  productForm.addEventListener('submit',event=>{calculate();const photos=document.getElementById('creator-product-main-photos');const isEditing=productForm.querySelector('input[name="action"]')?.value==='creator_update_marketplace_product';if(!productForm.reportValidity()||(!isEditing&&!photos.files.length)||photos.files.length>(isEditing?(photos.files.length?5:Math.max(0,5-keptCount())):5)){event.preventDefault();return;}if(money(discountValue.value)>money(discountValue.max||Number.MAX_SAFE_INTEGER)){event.preventDefault();discountValue.focus();alert('Discount value is greater than the allowed maximum.');return;}const submit=document.getElementById('creator-seller-add-product-submit');submit.disabled=true;submit.textContent=isEditing?'Saving Changes…':'Adding Product…';});
 }

 const closeAdd=()=>{if(productForm){if(mainPhotoField)mainPhotoField.required=true;if(productEditId)productEditId.value='';if(productTitle)productTitle.textContent='Add Product';if(productSubmit)productSubmit.textContent='Add Product';const action=productForm.querySelector('input[name="action"]');if(action)action.value='creator_add_marketplace_product';productForm.reset();const rows=document.getElementById('creator-product-variation-rows');if(rows)rows.innerHTML='';const preview=document.getElementById('creator-product-main-photo-preview');if(preview)preview.textContent='';const existingVariations=document.getElementById('creator-product-existing-variations');if(existingVariations)existingVariations.textContent='';existingMainPaths=[];removedMainPaths=[];document.getElementById('creator-product-removed-main-photos').value='';const subcategory=document.getElementById('creator-product-subcategory');if(subcategory){subcategory.innerHTML='<option value="">Select Subcategory</option>';subcategory.disabled=true;}const submit=document.getElementById('creator-seller-add-product-submit');if(submit){submit.disabled=false;submit.textContent='Add Product';}const discountType=document.getElementById('creator-product-discount-type');if(discountType){discountType.value='none';discountType.dispatchEvent(new Event('change',{bubbles:true}));}const retail=document.getElementById('creator-product-retail'),discountValue=document.getElementById('creator-product-discount-value'),selling=document.getElementById('creator-product-selling');if(retail)retail.value='';if(discountValue){discountValue.value='';discountValue.disabled=true;discountValue.placeholder='No discount selected';}if(selling)selling.value='';}if(addModal)addModal.hidden=true;};
 document.getElementById('creator-seller-add-product-open')?.addEventListener('click',openAdd);
 document.getElementById('creator-seller-add-product-cancel')?.addEventListener('click',closeAdd);
 const productSuccessModal=document.getElementById('creator-seller-product-success-modal');
 if(productSuccessModal)productSuccessModal.hidden=<?= $creatorSellerProductAddedSuccess === null ? 'true' : 'false' ?>;
 if(addModal)addModal.hidden=<?= $creatorSellerProductModalReopen ? 'false' : 'true' ?>;
 const deletePreview=document.getElementById('creator-seller-delete-preview-list');
 const deleteQuestion=document.getElementById('creator-seller-delete-question');
 const selectedProductDetails=()=>Array.from(document.querySelectorAll('#creator-seller-products-tbody .creator-seller-product-select:checked')).map(box=>{
  const row=box.closest('tr');if(!row)return null;
  const productName=row.querySelector('.creator-seller-product-name-details strong')?.textContent?.trim()||'—';
  const productCode=row.querySelector('.creator-seller-product-code strong')?.textContent?.trim()||'—';
  const barcodeText=row.querySelector('.creator-seller-product-code small')?.textContent?.replace(/^Barcode:\\s*/i,'').trim()||'';
  const variation=row.getAttribute('data-variation')?.trim()||'—';
  return {productName,productCode,barcodeText,variation};
 }).filter(Boolean);
 const makeHighlight=(label,value)=>{const line=document.createElement('p');line.className='creator-seller-delete-preview-line';line.append(document.createTextNode(label+' '));const strong=document.createElement('strong');strong.className='creator-seller-delete-highlight';strong.textContent=value||'—';line.append(strong);return line;};
 document.getElementById('creator-seller-products-delete-selected')?.addEventListener('click',()=>{
  const selected=selectedProductDetails();if(!selected.length||!deleteModal)return;
  if(deleteQuestion)deleteQuestion.textContent=selected.length===1?'Are you sure you want to delete the selected product?':'Are you sure you want to delete the selected products?';
  if(deletePreview){deletePreview.replaceChildren();selected.forEach((item,index)=>{
   const entry=document.createElement(selected.length===1?'div':'div');entry.className='creator-seller-delete-preview-item';
   if(selected.length>1){const number=document.createElement('span');number.className='creator-seller-delete-preview-number';number.textContent=(index+1)+'.';entry.append(number);}
   const details=document.createElement('div');details.append(makeHighlight('Product Name:',item.productName),makeHighlight('Product ID/Barcode:',item.productCode+(item.barcodeText?' / '+item.barcodeText:'')),makeHighlight('Variation:',item.variation));entry.append(details);deletePreview.append(entry);
  });}
  deleteModal.hidden=false;
 });
 document.getElementById('creator-seller-delete-cancel')?.addEventListener('click',()=>{if(deleteModal)deleteModal.hidden=true;});
 document.getElementById('creator-seller-delete-confirm')?.addEventListener('click',()=>{if(bulkForm&&bulkForm.querySelectorAll('.creator-seller-product-select:checked').length)bulkForm.requestSubmit();});
 const tbody=document.getElementById('creator-seller-products-tbody');
 if(tbody){
  const rows=Array.from(tbody.querySelectorAll('tr'));
  const deleteButton=document.getElementById('creator-seller-products-delete-selected');
  const selectAllHeader=document.getElementById('creator-seller-products-select-all-header');
  const checks=()=>Array.from(tbody.querySelectorAll('.creator-seller-product-select'));
  const syncSelection=()=>{const boxes=checks(),selected=boxes.filter(box=>box.checked).length,all=boxes.length>0&&selected===boxes.length;if(selectAllHeader){selectAllHeader.checked=all;selectAllHeader.indeterminate=selected>0&&!all;}if(deleteButton){deleteButton.disabled=selected===0;deleteButton.setAttribute('aria-disabled',selected===0?'true':'false');}boxes.forEach(box=>box.closest('tr')?.classList.toggle('is-selected',box.checked));};
  selectAllHeader?.addEventListener('change',()=>{checks().forEach(box=>box.checked=selectAllHeader.checked);syncSelection();});
  tbody.addEventListener('change',event=>{if(event.target.classList.contains('creator-seller-product-select'))syncSelection();});
  syncSelection();
  const filter=document.getElementById('creator-seller-products-filter');
  const size=document.getElementById('creator-seller-products-page-size');
  const info=document.getElementById('creator-seller-products-page-info');
  const infoTop=document.getElementById('creator-seller-products-page-info-top');
  const topNumbers=document.getElementById('creator-seller-products-page-numbers-top');
  const topButtons=['first','prev','next','last'].map(key=>document.getElementById('creator-seller-products-'+key+'-top'));
  const numbers=document.getElementById('creator-seller-products-page-numbers');
  const buttons=['first','prev','next','last'].map(key=>document.getElementById('creator-seller-products-'+key));
  let page=1;
  const filtered=()=>{const term=(filter?.value||'').trim().toLowerCase();return rows.filter(row=>!term||(row.dataset.search||'').includes(term));};
  const render=()=>{
   const matches=filtered(),perPage=Math.max(1,Number(size?.value||10)),pages=Math.max(1,Math.ceil(matches.length/perPage));
   page=Math.min(page,pages);rows.forEach(row=>row.hidden=true);
   matches.slice((page-1)*perPage,page*perPage).forEach(row=>row.hidden=false);
   const start=matches.length?(page-1)*perPage+1:0,end=Math.min(page*perPage,matches.length);
   if(info)info.textContent='Showing '+start+' to '+end+' of '+matches.length+' entries';
   if(infoTop)infoTop.textContent=info?.textContent||'';
   [numbers,topNumbers].forEach(container=>{if(container){container.textContent='';for(let n=1;n<=pages;n++){if(pages>7&&n>2&&n<pages-1&&Math.abs(n-page)>1){if(n===3||n===pages-2){const gap=document.createElement('span');gap.textContent='…';container.append(gap);}continue;}const b=document.createElement('button');b.type='button';b.textContent=String(n);b.className=n===page?'is-active':'';b.addEventListener('click',()=>{page=n;render();});container.append(b);}}});
   buttons.forEach((b,i)=>{if(b)b.disabled=[page===1,page===1,page===pages,page===pages][i];});
   topButtons.forEach((b,i)=>{if(b)b.disabled=[page===1,page===1,page===pages,page===pages][i];});
  };
  filter?.addEventListener('input',()=>{page=1;render();});size?.addEventListener('change',()=>{page=1;render();});
  buttons.forEach((b,i)=>b?.addEventListener('click',()=>{const pages=Math.max(1,Math.ceil(filtered().length/Math.max(1,Number(size?.value||10))));page=[1,Math.max(1,page-1),Math.min(pages,page+1),pages][i];render();}));
  topButtons.forEach((b,i)=>b?.addEventListener('click',()=>{const pages=Math.max(1,Math.ceil(filtered().length/Math.max(1,Number(size?.value||10))));page=[1,Math.max(1,page-1),Math.min(pages,page+1),pages][i];render();}));
  render();
 }
 const modal=document.getElementById('creator-seller-edit-modal');
 const dialog=modal?.querySelector('.creator-seller-edit-dialog');
 const open=document.querySelector('[data-open-seller-info-edit]');
 const form=modal?.querySelector('.creator-seller-edit-form');
 const permitOther=form?.querySelector('#seller-permit-other');
 const idOther=form?.querySelector('#seller-government-id-other');
 const terms=form?.querySelector('#seller-terms-accepted');
 const updateButton=form?.querySelector('#seller-update-info-button');
 const syncOther=(selector,input)=>{if(!input)return;const selected=Array.from(form.querySelectorAll(selector)).some(el=>el.checked);input.disabled=!selected;if(!selected)input.value='';};
 const syncTerms=()=>{
  if(!updateButton||!terms)return;
  const accepted=terms.checked===true;
  updateButton.disabled=!accepted;
  updateButton.setAttribute('aria-disabled',accepted?'false':'true');
  updateButton.classList.toggle('is-disabled',!accepted);
 };
 const syncControls=()=>{
  if(!form)return;
  syncOther('input[name="permits[]"][value="Other Permits/Licenses"]',permitOther);
  syncOther('input[name="government_ids[]"][value="Others"]',idOther);
  syncTerms();
 };
 function showModal(){
  if(!modal)return;
  modal.classList.add('is-open');modal.setAttribute('aria-hidden','false');
  document.body.style.overflow='hidden';
  modal.scrollTop=0;
  if(dialog)dialog.scrollTop=0;
  requestAnimationFrame(()=>{modal.scrollTop=0;if(dialog)dialog.scrollTop=0;});
 }
 function close(){
  if(!modal)return;
  if(form)form.reset();
  syncControls();
  if(dialog)dialog.scrollTop=0;
  modal.scrollTop=0;
  modal.classList.remove('is-open');modal.setAttribute('aria-hidden','true');
  document.body.style.overflow='';
 }
 if(open&&modal)open.addEventListener('click',showModal);
 if(modal&&document.querySelector('.creator-seller-edit-error'))showModal();
 document.querySelectorAll('[data-close-seller-info-edit]').forEach(b=>b.addEventListener('click',close));
 if(form){
  form.querySelectorAll('input[name="permits[]"]').forEach(el=>el.addEventListener('change',()=>syncOther('input[name="permits[]"][value="Other Permits/Licenses"]',permitOther)));
  form.querySelectorAll('input[name="government_ids[]"]').forEach(el=>el.addEventListener('change',()=>syncOther('input[name="government_ids[]"][value="Others"]',idOther)));
  if(terms){
   terms.checked=false;
   terms.addEventListener('change',syncTerms);
   terms.addEventListener('input',syncTerms);
   terms.addEventListener('click',()=>requestAnimationFrame(syncTerms));
  }
  if(updateButton)updateButton.disabled=true;
  syncControls();
  form.addEventListener('submit',event=>{
   if(!terms?.checked){event.preventDefault();syncTerms();terms?.focus();}
  });
 }
 document.addEventListener('keydown',e=>{if(e.key==='Escape'&&modal?.classList.contains('is-open'))close();});
})();
</script>
<?php if(!empty($_GET['seller_info_updated'])): ?><div class="creator-seller-update-success is-open" role="dialog" aria-modal="true"><div><h3>Seller Account Information Successfully Updated.</h3><p>You seller account information has been successfully updated.</p><button type="button" onclick="window.location.href='workspace.php?page=my-seller-page&amp;seller_section=shop-information'">OK</button></div></div><?php endif; ?>
<?php if(!empty($_GET['seller_reactivation_requested'])): ?><div class="creator-seller-reactivation-notice" role="status"><strong>Seller account reactivation requested.</strong> Your account is now pending approval. The My Seller Page menu will become available again once your seller account is approved.</div><?php endif; ?>
<?php if($activePage==="page-management"): ?>
<section id="page-management" class="creator-page-management">
<div class="section-head"><div><div class="eyebrow">Page Management</div><h2>Manage your content</h2><p class="muted">Create and organize your articles and media.</p></div></div>
<div class="creator-page-management-layout">
<aside class="creator-pm-sidebar" aria-label="Page Management menu">
<div class="creator-pm-group<?=in_array($pageSection,['articles','forums'],true)?' is-open':''?>" data-pm-group>
<button type="button" class="creator-pm-group-toggle<?=in_array($pageSection,['articles','forums'],true)?' active':''?>" aria-expanded="<?=in_array($pageSection,['articles','forums'],true)?'true':'false'?>" aria-controls="creator-pm-contents">
<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 4.5h14v15H5zM8 8h8M8 12h8M8 16h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Contents</span><span class="creator-pm-chevron" aria-hidden="true">⌄</span>
</button>
<div class="creator-pm-submenu" id="creator-pm-contents"<?=in_array($pageSection,['articles','forums'],true)?'':' hidden'?>>
<a href="workspace.php?page=page-management&amp;section=articles" class="creator-pm-submenu-link<?=$pageSection==='articles'?' active':''?>"<?=$pageSection==='articles'?' aria-current="page"':''?>>Articles</a>
<a href="workspace.php?page=page-management&amp;section=forums" class="creator-pm-submenu-link<?=$pageSection==='forums'?' active':''?>"<?=$pageSection==='forums'?' aria-current="page"':''?>>Forums</a>
</div></div>
<div class="creator-pm-group<?=in_array($pageSection,['photo-gallery','videos'],true)?' is-open':''?>" data-pm-group>
<button type="button" class="creator-pm-group-toggle<?=in_array($pageSection,['photo-gallery','videos'],true)?' active':''?>" aria-expanded="<?=in_array($pageSection,['photo-gallery','videos'],true)?'true':'false'?>" aria-controls="creator-pm-media">
<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2" stroke="currentColor" stroke-width="1.7"/><circle cx="9" cy="10" r="1.6" stroke="currentColor" stroke-width="1.5"/><path d="m5 17 5-4 3 2 3-3 3 5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Media</span><span class="creator-pm-chevron" aria-hidden="true">⌄</span>
</button>
<div class="creator-pm-submenu" id="creator-pm-media"<?=in_array($pageSection,['photo-gallery','videos'],true)?'':' hidden'?>>
<a href="workspace.php?page=page-management&amp;section=photo-gallery" class="creator-pm-submenu-link<?=$pageSection==='photo-gallery'?' active':''?>"<?=$pageSection==='photo-gallery'?' aria-current="page"':''?>>Photo Gallery</a>
<a href="workspace.php?page=page-management&amp;section=videos" class="creator-pm-submenu-link<?=$pageSection==='videos'?' active':''?>"<?=$pageSection==='videos'?' aria-current="page"':''?>>Videos</a>
</div></div>
</aside>
<div class="creator-pm-content">
<?php if($pageSection==='articles'): ?>
<div class="section-head creator-pm-content-head"><div><h3>Articles</h3><p class="muted">Your drafts and submitted articles.</p></div><a class="btn" href="content-edit.php">+ Create an Article</a></div>
<form class="searchbar" style="margin:0 0 18px" method="get"><input type="hidden" name="page" value="page-management"><input type="hidden" name="section" value="articles"><input name="q" value="<?=e($search)?>" placeholder="Search your articles…"><button class="btn">Search</button></form>
<div class="panel creator-pm-table"><table class="table"><thead><tr><th>Title</th><th>Category</th><th>Status</th><th>Updated</th><th>Manage</th></tr></thead><tbody><?php foreach($items as $item):?><tr><td><?=e($item['title'])?></td><td><?=e($item['category_name'])?><?php if(!empty($item['subcategory_name'])): ?><div class="muted" style="font-size:10px">↳ <?=e($item['subcategory_name'])?></div><?php endif; ?></td><td><span class="status"><?=e(str_replace('_',' ',$item['status']))?></span></td><td><?=e($item['updated_at'])?></td><td><a href="content-edit.php?id=<?=(int)$item['id']?>">Edit</a> · <a href="content-delete.php?id=<?=(int)$item['id']?>">Delete</a></td></tr><?php endforeach;?><?php if(!$items):?><tr><td colspan="5">No articles yet. Create your first article.</td></tr><?php endif;?></tbody></table></div>
<?php elseif($pageSection==='forums'): ?>
<div class="panel creator-pm-placeholder"><div class="eyebrow">Contents</div><h3>Forums</h3><p class="muted">Manage your Creator forums.</p></div>
<?php elseif($pageSection==='photo-gallery'): ?>
<div class="panel creator-pm-placeholder"><div class="eyebrow">Media</div><h3>Photo Gallery</h3><p class="muted">Manage your Creator photo gallery.</p></div>
<?php elseif($pageSection==='videos'): ?>
<div class="panel creator-pm-placeholder"><div class="eyebrow">Media</div><h3>Videos</h3><p class="muted">Manage your Creator videos.</p></div>
<?php endif; ?>
</div></div></section>
<script>
document.querySelectorAll('[data-pm-group] .creator-pm-group-toggle').forEach(toggle=>toggle.addEventListener('click',()=>{
 const group=toggle.closest('[data-pm-group]');
 const shouldOpen=!group.classList.contains('is-open');
 document.querySelectorAll('[data-pm-group]').forEach(other=>{
  const otherToggle=other.querySelector('.creator-pm-group-toggle');
  const submenu=other.querySelector('.creator-pm-submenu');
  const open=other===group&&shouldOpen;
  other.classList.toggle('is-open',open);
  otherToggle.setAttribute('aria-expanded',open?'true':'false');
  submenu.hidden=!open;
 });
}));
</script>
<?php endif; ?>
</section></main>
<style>
.creator-main-menu{position:relative;z-index:20;background:rgba(17,10,14,.97);border-top:1px solid rgba(255,255,255,.045);border-bottom:1px solid rgba(224,82,96,.24);box-shadow:0 8px 24px rgba(0,0,0,.2)}
.creator-main-menu-inner{display:flex;align-items:stretch;gap:8px;min-height:54px}
.creator-main-menu-link{position:relative;display:inline-flex;align-items:center;gap:9px;padding:0 19px;color:#cdbdc2;text-decoration:none;font-size:13px;font-weight:500;white-space:nowrap;transition:color .18s,background .18s}
.creator-main-menu-link svg{width:17px;height:17px;color:#c98795;flex:0 0 17px}
.creator-main-menu-link:hover{color:#fff;background:rgba(174,48,71,.1)}
.creator-main-menu-link.active{color:#fff;background:rgba(174,48,71,.13)}
.creator-main-menu-link.active:after{content:"";position:absolute;left:17px;right:17px;bottom:0;height:2px;background:#c43b53;border-radius:2px 2px 0 0}
.creator-main-menu-link-disabled{opacity:.42;cursor:not-allowed;pointer-events:none;user-select:none}
.creator-seller-reactivate-form{display:flex;align-items:center;margin:0 0 0 5px}
.creator-seller-reactivate-button{white-space:nowrap;font-size:11px;padding:8px 12px}

.creator-seller-info-heading{display:flex;align-items:center;justify-content:space-between;gap:14px}
.creator-seller-edit-button,.creator-seller-edit-actions button{border:1px solid rgba(226,174,111,.45);border-radius:8px;background:linear-gradient(135deg,#9f263d,#68182d);color:#fff;padding:10px 16px;font-size:11px;font-weight:800;cursor:pointer}
.creator-seller-edit-modal{display:none;position:fixed;inset:0;z-index:10050;align-items:flex-start;justify-content:center;overflow-y:auto;padding:18px;background:rgba(0,0,0,.78);backdrop-filter:blur(7px)}
.creator-seller-edit-modal.is-open{display:flex}
.creator-seller-edit-dialog{width:min(900px,100%);max-height:92vh;overflow:auto;padding:22px;border:1px solid rgba(224,82,96,.35);border-radius:15px;background:#170e13;color:#fff;box-shadow:0 24px 80px rgba(0,0,0,.55)}
.creator-seller-edit-modal-head{display:flex;align-items:center;justify-content:space-between;gap:14px;position:sticky;top:-22px;z-index:2;margin:-22px -22px 18px;padding:18px 22px;background:#170e13;border-bottom:1px solid rgba(255,255,255,.08)}
.creator-seller-edit-modal-head h3{margin:4px 0 0;font-size:19px}
.creator-seller-edit-close{width:34px;height:34px;border:1px solid rgba(255,255,255,.15);border-radius:8px;background:transparent;color:#fff;font-size:23px;cursor:pointer}
.creator-seller-edit-form h4{margin:22px 0 12px;padding-bottom:8px;border-bottom:1px solid rgba(224,82,96,.2);color:#f0c5ce;font-size:13px}
.creator-seller-edit-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.creator-seller-edit-grid label,.creator-seller-edit-single{display:flex;flex-direction:column;gap:6px;color:#cdbbc2;font-size:11px}
.creator-seller-edit-grid label.wide{grid-column:1/-1}
 .creator-seller-edit-form input:not([type=checkbox]):not([type=radio]):not([type=file]),.creator-seller-edit-form select,.creator-seller-edit-form textarea,.creator-seller-file-upload input{width:100%;min-height:38px;padding:9px 10px;border:1px solid rgba(255,255,255,.13);border-radius:7px;background:#24171e;color:#fff;font:inherit}
.creator-seller-edit-form .creator-seller-status-readonly:disabled,.creator-seller-edit-form input:disabled{background:#514a4e!important;border-color:#686064!important;color:#bcb5b8!important;opacity:1;cursor:not-allowed}
.creator-seller-sworn-options{display:flex;align-items:center;gap:18px;min-width:0;margin:0;padding:10px 12px;border:1px solid rgba(255,255,255,.12);border-radius:8px}
.creator-seller-sworn-options legend{padding:0 5px;color:#cdbbc2;font-size:11px}
.creator-seller-sworn-options label{display:flex;align-items:center;gap:6px;color:#e8d6dc;font-size:12px}
.creator-seller-sworn-options input{accent-color:#c43b53}
.creator-seller-edit-checks{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 14px}
.creator-seller-edit-checks label,.creator-seller-terms{display:flex;align-items:center;gap:8px;color:#d7c8ce;font-size:11px}
.creator-seller-edit-files{display:grid;gap:7px;margin-top:10px}
.creator-seller-edit-file{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:9px 11px;border:1px solid rgba(255,255,255,.1);border-radius:7px;color:#e8dce1;font-size:11px}
.creator-seller-edit-file>span:last-child{display:flex;align-items:center;gap:7px;white-space:nowrap}
.creator-seller-edit-file a{color:#f0d1a7}
.creator-seller-file-upload{display:flex;flex-direction:column;gap:7px;padding:11px;border:1px dashed rgba(226,174,111,.35);border-radius:8px;color:#e9cda8;font-size:11px}
.creator-seller-edit-single{margin-top:12px}
.creator-seller-terms{margin-top:18px}
.creator-seller-edit-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:22px;padding-top:16px;border-top:1px solid rgba(255,255,255,.1)}
.creator-seller-edit-actions button:first-child{background:transparent;border-color:rgba(255,255,255,.18)}
.creator-seller-edit-actions button:disabled,.creator-seller-edit-actions button.is-disabled{background:#514a4e!important;border-color:#686064!important;color:#bcb5b8!important;opacity:1;cursor:not-allowed;filter:none}
.creator-seller-edit-error{margin-bottom:14px;padding:11px;border:1px solid rgba(255,100,100,.3);border-radius:8px;color:#ffb7b7;font-size:12px}
.creator-seller-update-success{display:none;position:fixed;inset:0;z-index:10060;align-items:center;justify-content:center;padding:20px;background:rgba(0,0,0,.78)}
.creator-seller-update-success.is-open{display:flex}
.creator-seller-update-success>div{width:min(430px,100%);padding:25px;border:1px solid rgba(101,223,160,.35);border-radius:14px;background:#170e13;text-align:center;box-shadow:0 20px 70px #0008}
.creator-seller-update-success h3{margin:0 0 12px;color:#f4e4e9;font-size:17px}
.creator-seller-update-success p{color:#d4c2c9;font-size:12px;line-height:1.65}
.creator-seller-update-success button{padding:9px 22px;border:0;border-radius:7px;background:#9f263d;color:#fff;font-weight:800;cursor:pointer}

.creator-seller-workspace{padding:24px}.creator-seller-workspace-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:20px}.creator-seller-workspace-heading h2{margin:4px 0 6px}.creator-seller-workspace-status{padding:7px 12px;border:1px solid rgba(101,223,160,.28);border-radius:999px;background:rgba(42,157,104,.12);color:#65dfa0;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em}.creator-seller-workspace-layout{display:grid;grid-template-columns:245px minmax(0,1fr);gap:20px;align-items:start}.creator-seller-sidebar{padding:10px;border:1px solid rgba(224,82,96,.2);border-radius:13px;background:rgba(19,12,16,.82);box-shadow:0 12px 28px rgba(0,0,0,.18)}.creator-seller-menu-link{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid transparent;border-radius:9px;color:#d9c7cd;text-decoration:none;font-size:13px;font-weight:750}.creator-seller-menu-link:hover,.creator-seller-menu-link.active{border-color:rgba(196,59,83,.25);background:rgba(174,48,71,.17);color:#fff}.creator-seller-menu-icon{display:inline-grid;place-items:center;width:20px;color:#e0a0ad;font-size:19px}.creator-seller-menu-group{margin-top:7px;padding-top:7px;border-top:1px solid rgba(255,255,255,.07)}.creator-seller-menu-heading{display:flex;align-items:center;gap:10px;padding:10px 12px;color:#e6c4cc;font-size:12px;font-weight:850}.creator-seller-menu-heading>span{display:inline-grid;place-items:center;width:20px;color:#d58a9a;font-size:16px}.creator-seller-submenu{display:grid;gap:3px;padding:2px 0 4px 30px}.creator-seller-submenu-link{display:block;padding:9px 10px;border-left:2px solid rgba(255,255,255,.1);border-radius:0 7px 7px 0;color:#bdaeb4;text-decoration:none;font-size:11px}.creator-seller-submenu-link:hover,.creator-seller-submenu-link.active{border-left-color:#c43b53;background:rgba(174,48,71,.13);color:#fff}.creator-seller-workspace-content{min-width:0;padding:22px;border:1px solid rgba(224,82,96,.2);border-radius:13px;background:rgba(19,12,16,.72);box-shadow:0 12px 28px rgba(0,0,0,.16)}.creator-seller-content-heading{margin-bottom:18px}.creator-seller-content-heading h3{margin:4px 0 6px;color:#fff;font-size:20px}.creator-seller-information-card h4{margin:22px 0 12px;padding-bottom:9px;border-bottom:1px solid rgba(224,82,96,.18);color:#f0c5ce;font-size:13px}.creator-seller-information-card h4:first-child{margin-top:0}.creator-seller-information-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px 18px}.creator-seller-information-grid>div{display:flex;flex-direction:column;gap:5px;min-width:0;padding:12px;border:1px solid rgba(255,255,255,.07);border-radius:9px;background:rgba(255,255,255,.025)}.creator-seller-information-grid>div.wide{grid-column:1/-1}.creator-seller-information-grid span{color:#bdaeb4;font-size:10px}.creator-seller-information-grid strong{overflow-wrap:anywhere;color:#fff;font-size:12px;font-weight:700;white-space:pre-wrap}.creator-seller-muted-value{color:#a99aa0!important;font-weight:500!important}.creator-seller-file-list{display:flex;flex-wrap:wrap;gap:8px}.creator-seller-file-list a{display:inline-flex;padding:7px 10px;border:1px solid rgba(226,174,111,.25);border-radius:7px;background:rgba(226,174,111,.07);color:#f0d1a7;font-size:11px;text-decoration:none;overflow-wrap:anywhere}.creator-seller-file-list a:hover{background:rgba(226,174,111,.14)}.creator-seller-empty-state{display:grid;justify-items:center;gap:9px;min-height:230px;align-content:center;padding:25px;border:1px dashed rgba(224,82,96,.25);border-radius:12px;text-align:center}.creator-seller-empty-state>span{color:#d58a9a;font-size:30px}.creator-seller-empty-state strong{color:#fff;font-size:15px}.creator-seller-empty-state p{max-width:420px;margin:0;color:#bdaeb4;font-size:12px;line-height:1.6}
@media(max-width:900px){.creator-seller-workspace-layout{grid-template-columns:210px minmax(0,1fr);gap:14px}.creator-seller-workspace-content{padding:17px}}
@media(max-width:680px){.creator-seller-workspace{padding:16px}.creator-seller-workspace-layout{grid-template-columns:1fr}.creator-seller-sidebar{display:grid;grid-template-columns:1fr 1fr;gap:4px}.creator-seller-menu-link{grid-column:1/-1}.creator-seller-menu-group{margin-top:0}.creator-seller-information-grid{grid-template-columns:1fr}.creator-seller-information-grid>div.wide{grid-column:auto}.creator-seller-workspace-heading{align-items:center}}
.creator-seller-page-panel{padding:24px}
.creator-seller-page-summary{display:grid;grid-template-columns:minmax(130px,190px) 1fr;gap:12px;padding:18px;margin:18px 0;border:1px solid rgba(224,82,96,.2);border-radius:12px;background:rgba(255,255,255,.025)}
.creator-seller-page-summary span{color:#bdaeb4;font-size:12px}
.creator-seller-page-summary strong{color:#fff;font-size:13px}
.creator-seller-page-summary .creator-seller-active-status{color:#65dfa0}
.creator-seller-reactivation-notice{margin:14px 0;padding:13px 16px;border:1px solid rgba(241,190,65,.35);border-radius:10px;background:rgba(241,190,65,.09);color:#f4e6bd;font-size:12px;line-height:1.6}
@media(max-width:620px){.creator-main-menu-inner{align-items:center}.creator-seller-reactivate-form{padding:8px 0}.creator-seller-reactivate-button{font-size:10px;padding:7px 9px}.creator-seller-page-summary{grid-template-columns:1fr;gap:6px}}
.creator-dashboard-layout{display:block;padding-top:32px}
.creator-profile-panel{margin:26px 0;padding:24px}
.creator-profile-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding-bottom:20px;border-bottom:1px solid rgba(255,255,255,.08)}
.creator-profile-heading h2{margin:6px 0}
.creator-branding-preview{position:relative;margin:2px 0 48px}
.creator-profile-banner{height:145px;overflow:hidden;border-radius:12px;background:linear-gradient(120deg,#29121b,#5b1e32 55%,#1b1016);display:flex;align-items:center;justify-content:center;color:#c7aeb8;font-size:12px}
.creator-profile-banner img{width:100%;height:100%;object-fit:cover}
.creator-profile-avatar{position:absolute;left:22px;bottom:-34px;width:76px;height:76px;border-radius:50%;overflow:hidden;border:4px solid #21151b;background:#5c2638;display:grid;place-items:center;color:#fff;font-size:27px;font-weight:700}
.creator-profile-avatar img{width:100%;height:100%;object-fit:cover}
.creator-profile-subheading{font-size:12px;font-weight:700;color:#e7c4cf;margin:0 0 12px}
.creator-profile-subheading-spaced{margin-top:24px}
.creator-social-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.creator-profile-tile{display:flex;flex-direction:column;gap:7px;min-width:0;padding:14px;border:1px solid rgba(255,255,255,.08);border-radius:10px;background:rgba(255,255,255,.025)}
.creator-profile-tile>span{font-size:11px;color:#bba9b0;font-weight:600}
.creator-profile-tile strong,.creator-profile-tile a,.creator-profile-tile small{font-size:12px;overflow-wrap:anywhere;line-height:1.55}
.creator-profile-tile strong{color:#fff;font-weight:500}
.creator-profile-tile a{color:#ef9caf;text-decoration:none}
.creator-profile-tile a:hover{text-decoration:underline}
.creator-profile-tile small{color:#92828a}
.creator-posts-panel{padding:0;overflow-x:auto}
.creator-business-grid{grid-template-columns:repeat(3,minmax(0,1fr))}

.creator-profile-status{display:inline-flex;align-items:center;padding:6px 12px;border:1px solid rgba(91,190,133,.35);border-radius:999px;background:rgba(56,145,96,.13);color:#a7e4bd;font-size:11px;font-weight:700;white-space:nowrap}
.creator-profile-group{padding:20px 0;border-bottom:1px solid rgba(255,255,255,.07)}
.creator-profile-group:last-child{padding-bottom:0;border-bottom:0}
.creator-profile-group h3{margin:0 0 15px;color:#f1dce2;font-size:14px}
.creator-profile-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 28px}
.creator-profile-grid>div{display:flex;flex-direction:column;gap:5px;min-width:0}
.creator-profile-grid strong{font-size:13px;font-weight:600;overflow-wrap:anywhere;color:#fff}
.creator-profile-grid small{font-size:11px;color:#a9cdb5}
.creator-profile-grid.single{grid-template-columns:1fr}
.creator-profile-notes{font-weight:400!important;line-height:1.65;white-space:normal}
.creator-page-management{margin-top:32px;scroll-margin-top:18px}
.creator-page-management-layout{display:grid;grid-template-columns:245px minmax(0,1fr);gap:22px;align-items:start;margin-top:24px}
.creator-pm-sidebar{padding:10px;border:1px solid rgba(224,82,96,.2);border-radius:13px;background:rgba(19,12,16,.82);box-shadow:0 12px 28px rgba(0,0,0,.18)}
.creator-pm-group+.creator-pm-group{margin-top:7px}
.creator-pm-group-toggle{width:100%;display:flex;align-items:center;gap:11px;padding:13px 12px;border:1px solid transparent;border-radius:9px;background:transparent;color:#d9c7cd;text-align:left;font:inherit;font-size:13px;font-weight:650;cursor:pointer;transition:background .18s,color .18s,border-color .18s}
.creator-pm-group-toggle>svg{width:18px;height:18px;flex:0 0 18px;color:#d58a9a}
.creator-pm-group-toggle:hover,.creator-pm-group-toggle.active{color:#fff;background:rgba(174,48,71,.15);border-color:rgba(196,59,83,.2)}
.creator-pm-chevron{margin-left:auto;color:#c98795;font-size:17px;line-height:1;transition:transform .18s}
.creator-pm-group.is-open .creator-pm-chevron{transform:rotate(180deg)}
.creator-pm-submenu{display:grid;gap:4px;padding:5px 0 5px 29px}
.creator-pm-submenu[hidden]{display:none}
.creator-pm-submenu-link{display:block;padding:10px 11px;border-left:2px solid rgba(255,255,255,.1);border-radius:0 7px 7px 0;color:#bdaeb4;text-decoration:none;font-size:12px;transition:background .18s,color .18s,border-color .18s}
.creator-pm-submenu-link:hover,.creator-pm-submenu-link.active{color:#fff;background:rgba(174,48,71,.13);border-left-color:#c43b53}
.creator-pm-content{min-width:0}
.creator-pm-content-head{margin:0 0 17px}
.creator-pm-content-head h3,.creator-pm-placeholder h3{margin:0 0 5px;color:#f2e3e8;font-size:16px}
.creator-pm-content-head .muted,.creator-pm-placeholder .muted{margin:0;font-size:12px}
.creator-pm-table{overflow-x:auto}
.creator-pm-placeholder{min-height:150px;padding:25px}
.creator-pm-placeholder .btn{display:inline-flex;margin-top:17px}
@media(max-width:760px){.creator-page-management-layout{grid-template-columns:1fr;gap:16px}.creator-pm-sidebar{display:grid;grid-template-columns:1fr}.creator-pm-content-head{align-items:flex-start;gap:12px}}

#my-profile{scroll-margin-top:18px}
@media(max-width:620px){.creator-social-grid,.creator-business-grid{grid-template-columns:1fr}.creator-profile-banner{height:112px}.creator-main-menu-inner{overflow-x:auto;gap:0}.creator-main-menu-link{padding:0 13px;font-size:12px}.creator-profile-grid{grid-template-columns:1fr;gap:13px}.creator-profile-panel{padding:18px}.creator-profile-heading{flex-direction:column}.creator-dashboard-layout{padding-top:22px}}

.creator-profile-group.creator-profile-card{margin:16px 0;padding:20px;border:1px solid rgba(255,255,255,.12);border-radius:14px;box-shadow:0 12px 28px rgba(0,0,0,.18)}
.creator-profile-group.creator-profile-identity{background:linear-gradient(135deg,rgba(106,35,55,.58),rgba(54,22,35,.72))}
.creator-profile-group.creator-profile-social{background:linear-gradient(135deg,rgba(35,68,91,.58),rgba(22,39,57,.76))}
.creator-profile-group.creator-profile-business{background:linear-gradient(135deg,rgba(75,75,39,.58),rgba(43,48,27,.76))}
.creator-profile-group-heading{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:16px}
.creator-profile-group-heading h3{margin:0}
.creator-profile-edit{padding:7px 15px;font-size:12px}
.creator-profile-modal{display:none;position:fixed;inset:0;z-index:1000;align-items:center;justify-content:center;padding:20px;background:rgba(5,3,5,.78);backdrop-filter:blur(7px)}
.creator-profile-modal.is-open{display:flex}
.creator-profile-modal-dialog{width:min(580px,100%);max-height:min(88vh,850px);overflow:auto;padding:24px;border:1px solid rgba(225,151,170,.25);border-radius:16px;background:#21151c;box-shadow:0 24px 80px rgba(0,0,0,.55)}
/* Give the detailed Identity and Visual Branding form a larger 75% viewport workspace. */
#profile-modal-identity .creator-profile-modal-dialog{width:75vw;max-width:1100px;height:75vh;max-height:75vh;box-sizing:border-box;overflow-y:auto;overscroll-behavior:contain}
#profile-modal-identity .creator-profile-modal-dialog form{gap:11px}
#profile-modal-identity .creator-profile-modal-head{margin-bottom:14px;padding-bottom:10px}
#profile-modal-identity .creator-password-section{padding:11px;gap:8px}
@media(max-width:700px){#profile-modal-identity .creator-profile-modal-dialog{width:75vw;padding:16px}#profile-modal-identity .creator-name-fields{grid-template-columns:1fr}}

.creator-profile-modal-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid rgba(255,255,255,.09)}
.creator-profile-modal-head h3{margin:0;color:#f6e8ed;font-size:16px}
.creator-profile-modal-close{border:0;background:transparent;color:#e8cbd4;font-size:26px;line-height:1;cursor:pointer}
.creator-profile-modal form{display:grid;gap:15px}
.creator-name-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.creator-password-section{padding:15px;border:1px solid rgba(255,255,255,.1);border-radius:10px;background:rgba(0,0,0,.16);display:grid;gap:10px}
.creator-password-section h4{margin:0;color:#f1dce2;font-size:13px}
.creator-password-section p{margin:0;font-size:11px}
.creator-password-strength-track{height:7px;border-radius:20px;background:rgba(255,255,255,.12);overflow:hidden}
.creator-password-strength-track span{display:block;height:100%;width:0;background:#b63c55;transition:width .2s,background .2s}
.creator-password-strength small{font-size:11px;color:#cbb7bf}
.creator-password-requirements{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px 14px;margin:0;padding:0;list-style:none}
.creator-password-requirements li{font-size:11px;color:#bbaab1}
.creator-password-requirements li:before{content:"○";margin-right:7px;color:#d58b9b}
.creator-password-requirements li.is-valid{color:#a7e4bd}
.creator-password-requirements li.is-valid:before{content:"✓";color:#83d6a2}
@media(max-width:620px){.creator-name-fields,.creator-password-requirements{grid-template-columns:1fr}}
.creator-profile-modal label{display:grid;gap:7px;color:#e8d6dc;font-size:12px;font-weight:600}
.creator-profile-modal input:not([type=file]),.creator-profile-modal textarea,.creator-profile-modal input[type=file]{width:100%;box-sizing:border-box;padding:11px 12px;border:1px solid rgba(255,255,255,.13);border-radius:8px;background:#160f13;color:#fff;font:inherit;font-size:13px}
.creator-profile-modal input[type=file]{font-size:11px}
.creator-profile-modal textarea{resize:vertical;min-height:86px}
.creator-profile-modal label small{color:#a9949d;font-size:10px;font-weight:400}
.creator-profile-modal-actions{display:flex;justify-content:flex-end;gap:10px;padding-top:8px}
.creator-profile-save-notice{margin:0 0 18px;padding:11px 14px;border:1px solid rgba(91,190,133,.3);border-radius:9px;background:rgba(56,145,96,.12);color:#b7ebc9;font-size:12px}
body.profile-modal-open{overflow:hidden}
@media(max-width:620px){.creator-profile-group.creator-profile-card{padding:16px}.creator-profile-modal-dialog{padding:18px}.creator-profile-modal-actions{flex-wrap:wrap}}
.creator-upload-progress-dialog{display:grid;gap:14px;text-align:center;padding:28px}.creator-upload-progress-dialog h3{margin:0;color:#fff;font-size:17px}.creator-upload-progress-track{height:12px;border-radius:99px;overflow:hidden;background:rgba(255,255,255,.12);box-shadow:inset 0 1px 3px rgba(0,0,0,.35)}.creator-upload-progress-track span{display:block;width:0;height:100%;border-radius:inherit;background:linear-gradient(90deg,#8f203b,#e34b68);transition:width .12s ease}.creator-upload-progress-value{font-size:14px;color:#f5dce3;font-variant-numeric:tabular-nums}.creator-image-editor{display:grid;gap:9px;padding:12px;border:1px solid rgba(255,255,255,.1);border-radius:10px;background:rgba(0,0,0,.13)}.creator-image-preview-wrap{display:grid;gap:8px}.creator-image-preview-label{font-size:11px;color:#d7c0c8}.creator-image-preview{position:relative;overflow:hidden;background:#100b0e;border:1px solid rgba(255,255,255,.14);border-radius:9px;width:100%;height:150px}.creator-image-preview-draggable{cursor:grab;touch-action:none;user-select:none}.creator-image-preview-draggable.is-dragging{cursor:grabbing}.creator-image-preview.avatar-crop-preview{width:150px;height:150px;border-radius:50%;margin:0 auto}.creator-image-preview img{display:none;position:absolute;max-width:none;max-height:none;user-select:none;pointer-events:none}.creator-image-preview.has-image img{display:block}.creator-image-controls{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.creator-image-controls label{font-size:10px;color:#d8c5cc}.creator-image-controls input[type=range]{display:block;width:100%;padding:0!important;accent-color:#c43b53}@media(max-width:620px){.creator-image-controls{grid-template-columns:1fr;gap:7px}}.creator-profile-success-content{display:grid;justify-items:center;gap:12px;padding:18px 8px;text-align:center}.creator-profile-success-content h3{margin:0;color:#f6e8ed;font-size:16px;font-weight:600}.creator-profile-success-icon{display:grid;place-items:center;width:48px;height:48px;border:2px solid #83d6a2;border-radius:50%;color:#a7e4bd;font-size:28px;font-weight:700}
</style>
<style>

/* Full-viewport Creator Workspace layout */
html,body{width:100%;min-height:100%;margin:0}
body{min-height:100vh;overflow-x:hidden}
.creator-site-header>.wrap,.creator-main-menu-inner{width:100%;max-width:none;margin-left:0;margin-right:0;box-sizing:border-box;padding-left:clamp(16px,2.2vw,36px);padding-right:clamp(16px,2.2vw,36px)}
.creator-dashboard-layout{width:100%;max-width:none;margin:0;box-sizing:border-box;padding:clamp(18px,2.2vw,36px);min-height:calc(100vh - 116px)}
.creator-dashboard-layout>section{width:100%;min-width:0;max-width:none;box-sizing:border-box}
.creator-dashboard-layout .panel{max-width:none}
.creator-seller-workspace{width:100%;min-height:calc(100vh - 170px);box-sizing:border-box;padding:clamp(16px,2vw,32px)}
.creator-seller-workspace-layout{width:100%;grid-template-columns:minmax(220px,250px) minmax(0,1fr);gap:clamp(14px,1.5vw,24px)}
.creator-seller-sidebar,.creator-seller-workspace-content{min-width:0;box-sizing:border-box}
@media(max-width:900px){.creator-dashboard-layout{padding:18px}.creator-seller-workspace-layout{grid-template-columns:minmax(190px,220px) minmax(0,1fr)}}
@media(max-width:680px){.creator-dashboard-layout{padding:12px}.creator-seller-workspace{padding:12px}.creator-seller-workspace-layout{grid-template-columns:minmax(0,1fr)}}

.creator-product-photo-preview{display:flex;flex-wrap:wrap;gap:12px;margin-top:12px;align-items:flex-start}
.creator-product-photo-thumb{width:112px;min-width:0;display:flex;flex-direction:column;gap:6px;padding:7px;border:1px solid rgba(224,82,96,.28);border-radius:9px;background:rgba(12,8,11,.58);box-sizing:border-box}
.creator-product-photo-thumb img{display:block;width:100%;height:92px;object-fit:cover;border-radius:6px;background:#100b0e}
.creator-product-photo-thumb span{display:block;overflow:hidden;color:#e8d6dc;font-size:10px;text-overflow:ellipsis;white-space:nowrap}
.creator-product-photo-status{flex:0 0 100%;margin:0 0 2px;color:#cbb7bf;font-size:11px}

 
 /* Fit the complete My Products catalog within its available width without horizontal table scrolling. */
 .creator-seller-products-table{
  width:100%!important;min-width:0!important;max-width:100%!important;
  table-layout:fixed!important;border-collapse:collapse!important
 }
 .creator-seller-products-table-wrap{
  width:100%!important;max-width:100%!important;overflow-x:hidden!important
 }
 .creator-seller-products-table th,
 .creator-seller-products-table td{
  min-width:0!important;padding:6px 5px!important;
  font-size:9px!important;line-height:1.3!important;
  white-space:normal!important;overflow-wrap:anywhere!important;
  word-break:normal!important;vertical-align:middle!important
 }
 .creator-seller-products-table th{font-size:8px!important;letter-spacing:.025em!important}
 .creator-seller-products-table th:nth-child(1),.creator-seller-products-table td:nth-child(1){width:3%!important;padding-left:2px!important;padding-right:2px!important;text-align:center!important}
 .creator-seller-products-table th:nth-child(2),.creator-seller-products-table td:nth-child(2){width:11%!important}
 .creator-seller-products-table th:nth-child(3),.creator-seller-products-table td:nth-child(3){width:10%!important}
 .creator-seller-products-table th:nth-child(4),.creator-seller-products-table td:nth-child(4){width:16%!important}
 .creator-seller-products-table th:nth-child(5),.creator-seller-products-table td:nth-child(5){width:5%!important;text-align:center!important}
 .creator-seller-products-table th:nth-child(6),.creator-seller-products-table td:nth-child(6){width:8%!important;text-align:right!important}
 .creator-seller-products-table th:nth-child(7),.creator-seller-products-table td:nth-child(7){width:19%!important;text-align:left!important}
 .creator-seller-products-table th:nth-child(8),.creator-seller-products-table td:nth-child(8){width:8%!important;text-align:right!important}
 .creator-seller-products-table th:nth-child(9),.creator-seller-products-table td:nth-child(9){width:7%!important;text-align:center!important}
 .creator-seller-products-table th:nth-child(10),.creator-seller-products-table td:nth-child(10){width:13%!important;text-align:center!important}
 .creator-seller-products-table td strong{font-size:9px!important}
 .creator-seller-products-table td small{font-size:8px!important;line-height:1.25!important;margin-top:2px!important}
 .creator-seller-products-table .creator-seller-product-name{gap:4px!important}
 .creator-seller-products-table .creator-seller-product-variation-photo{width:48px!important;height:48px!important;max-width:100%!important}
 .creator-seller-products-table .creator-seller-product-name-details{gap:2px!important}
 .creator-seller-products-table .creator-seller-product-taxes small{margin:0 0 2px!important}
 .creator-seller-products-table .creator-seller-product-status{padding:3px 4px!important;font-size:8px!important;white-space:normal!important}
 .creator-seller-products-table .marketplace-barcode-sticker{max-width:100%!important;overflow:hidden!important}
 .creator-seller-products-table .marketplace-generated-barcode{display:block;width:100%!important;max-width:100%!important;height:auto!important;max-height:32px!important}
 .creator-seller-products-table .marketplace-actions{gap:3px!important;flex-wrap:wrap!important}
 .creator-seller-products-table .creator-seller-product-view summary{min-width:0!important;padding:4px 6px!important;font-size:8px!important}
 @media(max-width:900px){
  .creator-seller-products-table th,.creator-seller-products-table td{padding:5px 3px!important;font-size:8px!important}
  .creator-seller-products-table th{font-size:7px!important}
  .creator-seller-products-table td small{font-size:7px!important}
  .creator-seller-products-table .creator-seller-product-variation-photo{width:38px!important;height:38px!important}
 }
 

 
 /* Improve readability in the Product Name column while keeping the full table within the viewport. */
 .creator-seller-products-table th:nth-child(2),.creator-seller-products-table td:nth-child(2){width:10%!important}
 .creator-seller-products-table th:nth-child(3),.creator-seller-products-table td:nth-child(3){width:9%!important}
 .creator-seller-products-table th:nth-child(4),.creator-seller-products-table td:nth-child(4){width:23%!important}
 .creator-seller-products-table th:nth-child(6),.creator-seller-products-table td:nth-child(6){width:7%!important}
 .creator-seller-products-table th:nth-child(7),.creator-seller-products-table td:nth-child(7){width:17%!important}
 .creator-seller-products-table th:nth-child(8),.creator-seller-products-table td:nth-child(8){width:7%!important}
 .creator-seller-products-table th:nth-child(10),.creator-seller-products-table td:nth-child(10){width:12%!important}
 .creator-seller-products-table .creator-seller-product-name{
  align-items:flex-start!important;justify-content:flex-start!important;
  width:100%!important;min-width:0!important;gap:6px!important
 }
 .creator-seller-products-table .creator-seller-product-variation-photo{
  width:56px!important;height:56px!important;max-width:100%!important;
  object-fit:contain!important;flex:0 0 auto!important
 }
 .creator-seller-products-table .creator-seller-product-name-details{
  width:100%!important;min-width:0!important;overflow-wrap:anywhere!important;
  word-break:normal!important
 }
 .creator-seller-products-table .creator-seller-product-name-details strong{
  display:block!important;font-size:10px!important;line-height:1.4!important;
  white-space:normal!important;overflow-wrap:anywhere!important
 }
 .creator-seller-products-table .creator-seller-product-name-details small{
  display:block!important;font-size:9px!important;line-height:1.35!important;
  white-space:normal!important;overflow-wrap:anywhere!important
 }
 @media(max-width:900px){
  .creator-seller-products-table .creator-seller-product-variation-photo{width:42px!important;height:42px!important}
  .creator-seller-products-table .creator-seller-product-name-details strong{font-size:8px!important}
  .creator-seller-products-table .creator-seller-product-name-details small{font-size:7px!important}
 }


  /* Product identity text must use the full available Product Name column width. */
  .creator-seller-products-table th:nth-child(2),.creator-seller-products-table td:nth-child(2){width:9%!important}
  .creator-seller-products-table th:nth-child(3),.creator-seller-products-table td:nth-child(3){width:8%!important}
  .creator-seller-products-table th:nth-child(4),.creator-seller-products-table td:nth-child(4){width:27%!important}
  .creator-seller-products-table th:nth-child(7),.creator-seller-products-table td:nth-child(7){width:16%!important}
  .creator-seller-products-table th:nth-child(9),.creator-seller-products-table td:nth-child(9){width:6%!important}
  .creator-seller-products-table th:nth-child(10),.creator-seller-products-table td:nth-child(10){width:11%!important}
  .creator-seller-products-table td.creator-seller-product-name{
    display:flex!important;flex-direction:column!important;align-items:stretch!important;
    justify-content:flex-start!important;text-align:left!important;box-sizing:border-box!important;
    width:100%!important;min-width:0!important;padding-left:10px!important;padding-right:10px!important
  }
  .creator-seller-products-table .creator-seller-product-name-details{
    display:flex!important;flex-direction:column!important;align-items:stretch!important;
    align-self:stretch!important;flex:1 1 auto!important;width:100%!important;
    min-width:0!important;max-width:100%!important;box-sizing:border-box!important
  }
  .creator-seller-products-table .creator-seller-product-name-details strong,
  .creator-seller-products-table .creator-seller-product-name-details small{
    display:block!important;width:100%!important;max-width:100%!important;
    box-sizing:border-box!important;text-align:left!important;white-space:normal!important;
    overflow-wrap:anywhere!important;word-break:normal!important
  }
  .creator-seller-products-table .creator-seller-product-name-details strong{font-size:11px!important;line-height:1.4!important}
  .creator-seller-products-table .creator-seller-product-name-details small{font-size:10px!important;line-height:1.4!important}

/* Ensure the Add Product confirmation is a true viewport-level modal overlay. */
#creator-seller-product-success-modal:not([hidden]){
 position:fixed!important;inset:0!important;width:100vw;height:100vh;box-sizing:border-box;
 display:flex!important;align-items:center!important;justify-content:center!important;
 overflow-y:auto;z-index:10060;padding:20px;background:rgba(7,3,6,.78);
 backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);
}
#creator-seller-product-success-modal[hidden]{display:none!important}
#creator-seller-product-success-modal .marketplace-category-delete-success-ok{
 align-self:center;margin-left:auto;margin-right:auto;
}
@media(max-width:560px){
 #creator-seller-product-success-modal:not([hidden]){padding:14px}
 #creator-seller-product-success-modal .marketplace-category-delete-success-card{width:100%;max-height:calc(100vh - 28px);overflow-y:auto}
}

/* Seller Add Product success dialog matches Administrator Master Catalog success overlay. */
#creator-seller-product-success-modal{z-index:10060;align-items:center;justify-content:center;padding:20px;background:rgba(7,3,6,.78);backdrop-filter:blur(5px)}
#creator-seller-product-success-modal[hidden]{display:none!important}
#creator-seller-product-success-modal .marketplace-category-delete-success-card{box-sizing:border-box;width:min(100%,575px);min-height:358px;padding:35px 38px 32px;border:1px solid rgba(191,89,112,.42);border-radius:20px;background:#170f14;color:#f5e9ed;box-shadow:0 24px 80px rgba(0,0,0,.6);display:flex;flex-direction:column;align-items:center;text-align:center;font-family:Ubuntu,sans-serif}
#creator-seller-product-success-modal .marketplace-category-delete-success-mark{width:66px;height:66px;box-sizing:border-box;border:2px solid #63d49b;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#79e3ad;font:400 48px/1 Ubuntu,sans-serif;margin:0 auto 17px}
#creator-seller-product-success-modal h2{margin:0 0 15px;color:#f7e9ed;font:700 20px/1.35 Ubuntu,sans-serif}
#creator-seller-product-success-modal p{margin:0;color:#e9dce1;font:400 15px/1.55 Ubuntu,sans-serif}
#creator-seller-product-success-modal .marketplace-product-created-details{width:100%;margin:18px 0 22px;text-align:left}
#creator-seller-product-success-modal .marketplace-product-created-details p{margin:5px 0;font-size:14px}
#creator-seller-product-success-modal .marketplace-product-name-highlight{color:#e34b62!important;font-weight:800!important}
#creator-seller-product-success-modal .marketplace-product-id-highlight{color:#f0c84b!important;font-weight:800!important}
#creator-seller-product-success-modal .marketplace-product-brand-model-highlight{color:#e34b62!important;font-weight:800!important}
#creator-seller-product-success-modal .marketplace-generated-barcode{display:block;width:min(100%,420px);height:92px;margin:10px auto 16px;padding:8px;background:#fff;box-sizing:border-box}
#creator-seller-product-success-modal .marketplace-product-barcode-caption{margin:-8px 0 14px!important;color:#e9dce1!important;font:400 13px/1.4 Ubuntu,sans-serif!important;text-align:center}
#creator-seller-product-success-modal .marketplace-category-delete-success-ok{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;margin-top:auto;min-width:75px;height:59px;padding:0 22px;border:0;border-radius:8px;background:#c52f43;color:#120b0e;font:700 14px/1 Ubuntu,sans-serif;text-align:center;text-decoration:none;cursor:pointer}
#creator-seller-product-success-modal .marketplace-category-delete-success-ok:hover{background:#dc4055}
@media(max-width:560px){#creator-seller-product-success-modal .marketplace-category-delete-success-card{min-height:320px;padding:28px 22px}#creator-seller-product-success-modal h2{font-size:18px}}

.creator-product-photo-thumb{position:relative}.creator-product-photo-remove{position:absolute;top:4px;right:4px;display:grid;place-items:center;width:23px;height:23px;padding:0;border:1px solid #ff8190;border-radius:50%;background:#741b2d;color:#fff;font:700 17px/1 Ubuntu,sans-serif;cursor:pointer}.creator-product-photo-remove:hover{background:#b52b45}.creator-product-photo-count{flex:0 0 100%;margin:0 0 2px;color:#cbb7bf;font-size:11px}.creator-product-existing-variation span{white-space:normal;overflow-wrap:anywhere}.creator-product-existing-variation{width:180px}

.creator-product-variation-current-photo{display:flex;align-items:center;gap:9px;margin-top:7px;padding:7px;border:1px solid rgba(190,150,165,.28);border-radius:7px;background:rgba(35,22,29,.55)}.creator-product-variation-current-photo img{width:68px;height:68px;object-fit:cover;border-radius:5px;border:1px solid rgba(255,255,255,.18)}.creator-product-variation-current-photo span{font-size:11px;color:#d7c4cc}
</style>

<style id="creator-products-column-widths-side-by-side">
/* Rebalance My Products columns and reserve enough room for Edit + View on one line. */
.creator-seller-products-table th:nth-child(1),.creator-seller-products-table td:nth-child(1){width:3%!important}
.creator-seller-products-table th:nth-child(2),.creator-seller-products-table td:nth-child(2){width:9%!important}
.creator-seller-products-table th:nth-child(3),.creator-seller-products-table td:nth-child(3){width:8%!important}
.creator-seller-products-table th:nth-child(4),.creator-seller-products-table td:nth-child(4){width:23%!important}
.creator-seller-products-table th:nth-child(5),.creator-seller-products-table td:nth-child(5){width:5%!important}
.creator-seller-products-table th:nth-child(6),.creator-seller-products-table td:nth-child(6){width:7%!important}
.creator-seller-products-table th:nth-child(7),.creator-seller-products-table td:nth-child(7){width:16%!important}
.creator-seller-products-table th:nth-child(8),.creator-seller-products-table td:nth-child(8){width:7%!important}
.creator-seller-products-table th:nth-child(9),.creator-seller-products-table td:nth-child(9){width:6%!important}
.creator-seller-products-table th:nth-child(10),.creator-seller-products-table td:nth-child(10){width:15%!important;min-width:124px!important}
.creator-seller-products-table .creator-seller-product-actions{display:flex!important;flex-direction:row!important;align-items:center!important;justify-content:center!important;gap:4px!important;flex-wrap:nowrap!important;white-space:nowrap!important}
.creator-seller-products-table .creator-seller-product-actions .creator-seller-product-edit,
.creator-seller-products-table .creator-seller-product-actions .creator-seller-product-view{flex:0 0 58px!important;width:58px!important;min-width:58px!important;margin:0!important}
</style>

<style id="creator-products-name-records-fill-column">
/* Let every Product Name record use the complete available column width. */
.creator-seller-products-table td.creator-seller-product-name{
 box-sizing:border-box!important;width:100%!important;max-width:100%!important;
 min-width:0!important;align-items:stretch!important;justify-content:flex-start!important;
 padding-left:7px!important;padding-right:7px!important;overflow:visible!important
}
.creator-seller-products-table td.creator-seller-product-name .creator-seller-product-name-details{
 display:flex!important;flex:1 1 100%!important;align-self:stretch!important;
 width:100%!important;min-width:0!important;max-width:100%!important;
 box-sizing:border-box!important;align-items:stretch!important
}
.creator-seller-products-table td.creator-seller-product-name .creator-seller-product-name-details strong,
.creator-seller-products-table td.creator-seller-product-name .creator-seller-product-name-details small{
 display:block!important;flex:0 0 auto!important;width:100%!important;
 min-width:0!important;max-width:100%!important;box-sizing:border-box!important;
 text-align:left!important;white-space:normal!important;overflow:visible!important;
 overflow-wrap:anywhere!important;word-break:normal!important
}
</style>

<style>
/* Dynamic Reorder Status colors in My Seller Page > Products > My Inventory > Add Inventory. */
#ci-reorder-status.reorder-sufficient{background-color:#22c55e!important;border-color:#16a34a!important;color:#082b15!important;font-weight:700;appearance:none;-webkit-appearance:none}
#ci-reorder-status.reorder-low-stock{background-color:#f59e0b!important;border-color:#d97706!important;color:#2b1900!important;font-weight:700;appearance:none;-webkit-appearance:none}
#ci-reorder-status.reorder-critical{background-color:#dc2626!important;border-color:#b91c1c!important;color:#fff!important;font-weight:700;appearance:none;-webkit-appearance:none}
#ci-reorder-status.reorder-on-order{background-color:#3b82f6!important;border-color:#2563eb!important;color:#fff!important;font-weight:700;appearance:none;-webkit-appearance:none}
#ci-reorder-status.reorder-overstocked{background-color:#9ca3af!important;border-color:#6b7280!important;color:#202124!important;font-weight:700;appearance:none;-webkit-appearance:none}
</style>
</body></html>

<style id="creator-inventory-total-stock-column">.creator-inventory-table .creator-inventory-total-stock{vertical-align:top!important;text-align:left!important;font:11px Ubuntu,sans-serif!important;overflow-wrap:anywhere!important}.creator-inventory-table .creator-inventory-total-stock strong{display:block!important;font:700 11px Ubuntu,sans-serif!important}.creator-inventory-table .creator-inventory-total-stock b{display:block!important;margin-top:5px!important;color:#f0c94a!important;font:700 11px Ubuntu,sans-serif!important}</style>
<style id="creator-inventory-six-column-fit">
.creator-inventory-table th:nth-child(1),.creator-inventory-table td:nth-child(1){width:4%!important}
.creator-inventory-table th:nth-child(2){width:22%!important}
.creator-inventory-table th:nth-child(3){width:14%!important}
.creator-inventory-table th:nth-child(4){width:23%!important}
.creator-inventory-table th:nth-child(5){width:19%!important}
.creator-inventory-table th:nth-child(6){width:18%!important}
</style>


<style id="creator-inventory-edit-batch-marketplace-match">
/* Match the Edit Batch/Lot control in Marketplace > Stock Levels & Locations. */
.creator-inventory-table .creator-inventory-edit-batch{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 112px!important;width:112px!important;min-width:112px!important;max-width:112px!important;
 min-height:28px!important;height:28px!important;max-height:28px!important;box-sizing:border-box!important;
 margin-top:7px!important;padding:5px 8px!important;border:1px solid rgba(234,190,77,.55)!important;border-radius:999px!important;
 background:rgba(234,190,77,.16)!important;color:#ffe29a!important;
 font:600 10px Ubuntu,sans-serif!important;letter-spacing:.02em!important;line-height:1!important;
 text-decoration:none!important;white-space:nowrap!important;cursor:pointer!important;
 transition:background .18s ease,border-color .18s ease,transform .18s ease!important;
}
.creator-inventory-table .creator-inventory-edit-batch:hover{
 border-color:rgba(255,213,91,.85)!important;background:rgba(234,190,77,.30)!important;color:#fff0bd!important;transform:translateY(-1px)!important;
}
.creator-inventory-table .creator-inventory-edit-batch:focus-visible{
 outline:2px solid #e17a8d!important;outline-offset:2px!important;
}
</style>

<style id="creator-products-match-inventory-typography">
/* My Products table typography matches My Inventory: Ubuntu, 11px headers and records. */
.creator-seller-products-table,
.creator-seller-products-table thead,
.creator-seller-products-table tbody,
.creator-seller-products-table th,
.creator-seller-products-table td,
.creator-seller-products-table th *,
.creator-seller-products-table td *,
.creator-seller-products-table td small,
.creator-seller-products-table td strong,
.creator-seller-products-table td span,
.creator-seller-products-table td a,
.creator-seller-products-table td button{
 font-family:Ubuntu,sans-serif!important;
 font-size:11px!important;
}
.creator-seller-products-table th,
.creator-seller-products-table td{
 line-height:1.35!important;
}
</style>

<style id="creator-products-actions-status-sizing">
/* My Products: View matches the rectangular Edit button; status badges use the same footprint but remain pill-shaped. */
.creator-seller-products-table .creator-seller-product-actions .creator-seller-product-edit,
.creator-seller-products-table .creator-seller-product-actions .creator-seller-product-view summary{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 box-sizing:border-box!important;width:58px!important;min-width:58px!important;max-width:58px!important;
 height:28px!important;min-height:28px!important;padding:0!important;
 border-radius:7px!important;font:600 11px Ubuntu,sans-serif!important;line-height:1!important;
 white-space:nowrap!important;
}
.creator-seller-products-table .creator-seller-product-actions .creator-seller-product-view summary{
 border-radius:7px!important;border:1px solid rgba(208,139,158,.38)!important;
 background:rgba(125,45,67,.16)!important;color:#f0c4cf!important;
}
.creator-seller-products-table .creator-seller-product-status{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 box-sizing:border-box!important;width:58px!important;min-width:58px!important;max-width:58px!important;
 height:28px!important;min-height:28px!important;padding:0!important;
 border-radius:999px!important;font:700 11px Ubuntu,sans-serif!important;line-height:1!important;
 white-space:nowrap!important;
}
</style>

<style id="creator-inventory-delete-confirm-layout">
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions{display:flex!important;justify-content:center!important;align-items:center!important;gap:16px!important;margin-top:22px!important}
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions button{min-width:112px!important}
#creator-inventory-delete-confirm-list .creator-inventory-delete-detail{display:flex;gap:6px;align-items:baseline;margin:10px 0;font:12px Ubuntu,sans-serif}
#creator-inventory-delete-confirm-list .creator-inventory-delete-detail strong{font-weight:800;color:#f0c84b}
#creator-inventory-delete-confirm-list .creator-inventory-delete-table-wrap{width:100%;overflow-x:auto}
#creator-inventory-delete-confirm-list table{width:100%;border-collapse:collapse;font:12px Ubuntu,sans-serif}
#creator-inventory-delete-confirm-list th,#creator-inventory-delete-confirm-list td{padding:9px 8px;border-bottom:1px solid rgba(255,255,255,.12);text-align:left}
#creator-inventory-delete-confirm-list th{font-weight:800;color:#f5e9ed}
#creator-inventory-delete-confirm-list .creator-inventory-delete-row-number{text-align:right;width:34px}
#creator-inventory-delete-confirm-list .creator-inventory-delete-product-id{color:#f0c84b;font-weight:800}
#creator-inventory-delete-confirm-list .creator-inventory-delete-product-name{color:#e34b62;font-weight:800}
#marketplace-inventory-delete-confirm-modal .users-delete-modal-actions{display:flex;justify-content:center;gap:16px!important}

/* My Inventory delete confirmation: requested typography, readable spacing, and separated actions. */
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-title{
 font:700 25px/1.35 Ubuntu,sans-serif!important;
 margin-bottom:16px!important;
}
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-copy{
 font:400 15px/1.7 Ubuntu,sans-serif!important;
 line-height:1.7!important;
 margin:0 0 16px!important;
}
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list *{
 font-family:Ubuntu,sans-serif!important;
}
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list .creator-inventory-delete-detail{
 font-size:15px!important;
 line-height:1.7!important;
 margin:12px 0!important;
}
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list .creator-inventory-delete-detail span,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list .creator-inventory-delete-detail strong{
 font-size:15px!important;
 line-height:1.7!important;
}
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list table,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list th,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list td,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list .creator-inventory-delete-row-number,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list .creator-inventory-delete-product-id,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list .creator-inventory-delete-product-name{
 font-size:14px!important;
 line-height:1.65!important;
}
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list th,
#creator-inventory-delete-confirm-modal #creator-inventory-delete-confirm-list td{
 padding-top:10px!important;padding-bottom:10px!important;
}
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions{
 gap:18px!important;
 margin-top:24px!important;
}
</style>

<style id="creator-inventory-delete-buttons-match-stock-levels">
/* Reuse the exact button variants and horizontal action layout from Stock Levels & Locations. */
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions,
#creator-inventory-delete-confirm-modal .users-delete-modal-actions{
 display:flex!important;justify-content:center!important;align-items:center!important;gap:16px!important;
}
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions .btn.light,
#creator-inventory-delete-confirm-modal .users-delete-modal-actions .btn.light{
 /* Cancel uses the shared Marketplace light button treatment. */
}
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions .btn.bulk-delete,
#creator-inventory-delete-confirm-modal .users-delete-modal-actions .btn.bulk-delete{
 /* Delete uses the shared Marketplace destructive button treatment. */
}
</style>

<style id="creator-inventory-delete-modal-width-and-rectangular-buttons">
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal{
 width:800px!important;
 max-width:calc(100vw - 32px)!important;
 box-sizing:border-box!important;
}
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions button,
#creator-inventory-delete-confirm-modal .creator-seller-delete-modal-actions .btn,
#creator-inventory-delete-confirm-modal .users-delete-modal-actions button,
#creator-inventory-delete-confirm-modal .users-delete-modal-actions .btn{
 border-radius:4px!important;
}
</style>

<style id="creator-inventory-add-success-ok-rectangular">
#creator-inventory-save-success.creator-inventory-add-success .marketplace-category-delete-success-ok{
 min-width:68px!important;
 height:36px!important;
 padding:0 16px!important;
 font-size:12px!important;
 line-height:1!important;
 border-radius:4px!important;
}
</style>

<style id="creator-inventory-delete-success-ok-rectangular">
#creator-inventory-delete-success .marketplace-category-delete-success-ok{
 min-width:68px!important;
 height:36px!important;
 padding:0 16px!important;
 font-size:12px!important;
 line-height:1!important;
 border-radius:4px!important;
}
</style>

<script id="creator-inventory-delete-confirm-workflow">
(()=>{const table=document.querySelector('.creator-inventory-table');if(!table)return;
const all=document.getElementById('creator-inventory-all'),button=document.getElementById('creator-inventory-delete-selected'),form=document.getElementById('creator-inventory-delete-form'),modal=document.getElementById('creator-inventory-delete-confirm-modal'),copy=document.getElementById('creator-inventory-delete-confirm-copy'),list=document.getElementById('creator-inventory-delete-confirm-list'),confirm=document.getElementById('creator-inventory-delete-confirm'),cancel=document.getElementById('creator-inventory-delete-cancel');
const boxes=()=>Array.from(table.querySelectorAll('.creator-inventory-check'));const selected=()=>boxes().filter(x=>x.checked);const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const sync=()=>{const bs=boxes(),chosen=selected();if(button)button.disabled=!chosen.length;if(all){const n=bs.filter(x=>x.checked).length;all.checked=bs.length>0&&n===bs.length;all.indeterminate=n>0&&n<bs.length;all.disabled=!bs.length;}bs.forEach(x=>x.closest('tr')?.classList.toggle('is-selected',x.checked));};
const close=()=>{if(modal)modal.hidden=true;};
const prepare=()=>{const rows=selected().map(x=>x.closest('tr')).filter(Boolean);if(!rows.length)return;const n=rows.length;if(copy)copy.textContent='Are you sure you want to delete the selected inventory record'+(n===1?'?':'s?')+' This will permanently remove the selected inventory data. The associated product records will remain in the Products page.';
if(list){list.innerHTML=n===1?'<div class="creator-inventory-delete-detail"><span>Product Name:</span><strong class="creator-inventory-delete-product-name">'+esc(rows[0].dataset.name)+'</strong></div><div class="creator-inventory-delete-detail"><span>Product ID:</span><strong class="creator-inventory-delete-product-id">'+esc(rows[0].dataset.code)+'</strong></div>':'<div class="creator-inventory-delete-table-wrap"><table><thead><tr><th aria-label="Row number"></th><th>Product ID</th><th>Product Name</th></tr></thead><tbody>'+rows.map((r,i)=>'<tr><td class="creator-inventory-delete-row-number">'+(i+1)+'.</td><td><strong class="creator-inventory-delete-product-id">'+esc(r.dataset.code)+'</strong></td><td><strong class="creator-inventory-delete-product-name">'+esc(r.dataset.name)+'</strong></td></tr>').join('')+'</tbody></table></div>';}
if(modal)modal.hidden=false;};
button?.addEventListener('click',prepare);cancel?.addEventListener('click',close);
confirm?.addEventListener('click',()=>{const chosen=selected();if(!chosen.length){close();sync();return;}form?.querySelectorAll('input[name="selected_inventory[]"]').forEach(x=>x.remove());chosen.forEach(x=>{const input=document.createElement('input');input.type='hidden';input.name='selected_inventory[]';input.value=x.value;form?.append(input);});form?.requestSubmit();});
all?.addEventListener('change',()=>{boxes().forEach(x=>x.checked=all.checked);sync();});table.addEventListener('change',e=>{if(e.target instanceof HTMLInputElement&&e.target.matches('.creator-inventory-check'))sync();});sync();
})();
</script>
