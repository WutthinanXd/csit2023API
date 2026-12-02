<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Accept");

if (isset($_SERVER["REQUEST_METHOD"]) && $_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    http_response_code(200);
    exit;
}  

header("Content-Type: application/json; charset=utf-8");
require_once("db_conn.php");
mysqli_query($conn, "SET NAMES utf8");

$method = $_SERVER["REQUEST_METHOD"];

// ----------------------------------------------------
// 1. กรณีส่งข้อมูลมาเพิ่ม หรือ แก้ไขอาจารย์ (POST)
// ----------------------------------------------------
if ($method == "POST") {
    $action = $_POST['action'] ?? '';
    
    // --- เพิ่มอาจารย์ใหม่ ---
    if ($action == 'insert') {
        $teacher_id      = mysqli_real_escape_string($conn, $_POST['teacher_id'] ?? '');
        $teacher_name    = mysqli_real_escape_string($conn, $_POST['teacher_name'] ?? '');
        $teacher_surname = mysqli_real_escape_string($conn, $_POST['teacher_surname'] ?? '');
        $depart_id       = mysqli_real_escape_string($conn, $_POST['depart_id'] ?? '');

        if (empty($teacher_id) || empty($teacher_name) || empty($teacher_surname) || empty($depart_id)) {
            echo json_encode(array("status" => "error", "message" => "กรุณากรอกข้อมูลให้ครบถ้วน"));
            mysqli_close($conn);
            exit;
        }

        $image_file = 'default.png';
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $upload_dir = 'uploads/teachers/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $new_filename = 'teacher_' . $teacher_id . '_' . time() . '.' . $file_ext;
            $target_file = $upload_dir . $new_filename;

            if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                $image_file = $new_filename;
            }
        }

        $sql = "INSERT INTO teachers (teacher_id, teacher_name, teacher_surname, depart_id, image_file) 
                VALUES ('$teacher_id', '$teacher_name', '$teacher_surname', '$depart_id', '$image_file')";

        if (mysqli_query($conn, $sql)) {
            echo json_encode(array("status" => "success", "message" => "เพิ่มข้อมูลอาจารย์สำเร็จ"));
        } else {
            echo json_encode(array("status" => "error", "message" => "ไม่สามารถบันทึกข้อมูลได้: " . mysqli_error($conn)));
        }
        mysqli_close($conn);
        exit;
    }

    // --- แก้ไขข้อมูลอาจารย์ ---
    if ($action == 'update') {
        $teacher_id      = mysqli_real_escape_string($conn, $_POST['teacher_id'] ?? '');
        $teacher_name    = mysqli_real_escape_string($conn, $_POST['teacher_name'] ?? '');
        $teacher_surname = mysqli_real_escape_string($conn, $_POST['teacher_surname'] ?? '');
        $depart_id       = mysqli_real_escape_string($conn, $_POST['depart_id'] ?? '');

        if (empty($teacher_id) || empty($teacher_name) || empty($teacher_surname) || empty($depart_id)) {
            echo json_encode(array("status" => "error", "message" => "กรุณากรอกข้อมูลให้ครบถ้วน"));
            mysqli_close($conn);
            exit;
        }

        // กรณีผู้ใช้เลือกอัปโหลดรูปภาพใหม่
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $upload_dir = 'uploads/teachers/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $new_filename = 'teacher_' . $teacher_id . '_' . time() . '.' . $file_ext;
            $target_file = $upload_dir . $new_filename;

            if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                $sql = "UPDATE teachers 
                        SET teacher_name = '$teacher_name', 
                            teacher_surname = '$teacher_surname', 
                            depart_id = '$depart_id', 
                            image_file = '$new_filename' 
                        WHERE teacher_id = '$teacher_id'";
            } else {
                echo json_encode(array("status" => "error", "message" => "อัปโหลดรูปภาพใหม่ไม่สำเร็จ"));
                mysqli_close($conn);
                exit;
            }
        } else {
            // หากไม่อัปโหลดรูปภาพใหม่ ให้คงรูปเดิมไว้
            $sql = "UPDATE teachers 
                    SET teacher_name = '$teacher_name', 
                        teacher_surname = '$teacher_surname', 
                        depart_id = '$depart_id' 
                    WHERE teacher_id = '$teacher_id'";
        }

        if (mysqli_query($conn, $sql)) {
            echo json_encode(array("status" => "success", "message" => "แก้ไขข้อมูลอาจารย์สำเร็จ"));
        } else {
            echo json_encode(array("status" => "error", "message" => "ไม่สามารถแก้ไขข้อมูลได้: " . mysqli_error($conn)));
        }
        mysqli_close($conn);
        exit;
    }
}

// ----------------------------------------------------
// 2. กรณีเรียกดูรายชื่ออาจารย์ (GET)
// ----------------------------------------------------
$sql = "SELECT teacher_id, teacher_name, teacher_surname, depart_id, image_file
        FROM teachers
        ORDER BY teacher_id";

$result = mysqli_query($conn, $sql);

if (!$result) {
    echo json_encode(array(
        "status" => "error",
        "message" => "Query ผิดพลาด: " . mysqli_error($conn)
    ));
    mysqli_close($conn);
    exit;
}

$teachers = array();
while ($row = mysqli_fetch_assoc($result)) {
    $row['image_url'] = 'uploads/teachers/' . $row['image_file'];
    $teachers[] = $row;
}

echo json_encode(array(
    "status" => "success",
    "teachers" => $teachers
));

mysqli_close($conn);
?>