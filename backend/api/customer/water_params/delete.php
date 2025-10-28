<?php
require_once '../../../../includes/db.php';
session_start();

if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit;
}
$pid = (int)($_GET['id'] ?? 0);

$username = $_SESSION['username'];
$st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?");
$st->bind_param("s",$username); $st->execute();
$user=$st->get_result()->fetch_assoc(); if(!$user){ echo "<script>alert('Không tìm thấy user');history.back();</script>"; exit; }
$uid=(int)$user['UserID'];

$q="SELECT 1 FROM WaterParameter WP JOIN Pond P ON WP.PondID=P.PondID
    WHERE WP.ParameterID=? AND P.UserID=?";
$st=$conn->prepare($q); $st->bind_param("ii",$pid,$uid); $st->execute();
if(!$st->get_result()->fetch_assoc()){
  echo "<script>alert('Không có quyền xoá'); window.location.href='/HeThongChamSocCaKoi/frontend/monitor/water_params.php';</script>"; exit;
}
$conn->query("DELETE FROM WaterParameter WHERE ParameterID=".$pid);
header("Location: /HeThongChamSocCaKoi/frontend/monitor/water_params.php"); exit;
