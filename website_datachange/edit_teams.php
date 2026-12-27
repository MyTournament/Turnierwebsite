<?php
// SICHERHEIT: MUSS vor dem ersten session_start() der Anfrage eingebunden werden.
include_once '../website_functionalities/session_bootstrap.php';

//########################
include_once '../database/db_connection.php';
include_once 'edit_interface.php';
// Output-Buffer aktivieren, damit Debug-/Backup-Logs die Header-Weiterleitung nicht blockieren
if (!headers_sent()) {
    ob_start();
}
//DATENBANKBACKUP MACHEN
//include_once '../database/db_backup.php';
//########################

//$TeamnameR = $_POST['Teamname'];
//$KuerzelR = $_POST['Kuerzel'];
//$Spieler1R = $_POST['Spieler1'];
//$tel1R = $_POST['tel1'];
//$Spieler2R = $_POST['Spieler2'];
//$tel2R = $_POST['tel2'];
//$Spieler3R = $_POST['Spieler3'];
//$tel3R = $_POST['tel3'];
//if(strlen($Teamname)>2 && strlen($Spieler1)>2){

    $action = isset($_POST['action']) ? $_POST['action'] : '';
    // Captcha-Check: nur Captcha pr�fen, Formularwerte merken und zur�ck zu #anmelden
    if (isset($_POST['cb_action']) && $_POST['cb_action'] === 'check') {
        if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
        require_once __DIR__ . '/../website_functionalities/captcha_blanki.php';
        $res = CaptchaBlanki::preverify($_POST);
        // Eingaben f�r erneutes Anzeigen merken
        $keep = ['Teamname','Spieler1','tel1','Spieler2','tel2','Spieler3','tel3','Kuerzel','Passwort','Mail','woher_erfahren'];
        $snap = [];
        foreach ($keep as $k) { if (isset($_POST[$k])) { $snap[$k] = $_POST[$k]; } }
        $_SESSION['register_form_data'] = $snap;
        $statusMessage = $res['ok']
            ? 'Captcha best�tigt. Du kannst jetzt absenden.'
            : (($res['remaining']>0) ? ('Captcha falsch. Verbleibende Versuche: '.$res['remaining']) : 'Captcha 3x fehlgeschlagen. Die Seite wurde neu geladen.');
        
        $_SESSION['flash_error_register'] = $statusMessage;
        $_SESSION['captcha_remaining_register'] = isset($res['remaining']) ? (int)$res['remaining'] : 3;
        $_SESSION['captcha_attempted_register'] = 1;
        header("Location: /#anmelden");
        exit;
    }


    if($action == 'Anmelden'){
        echo "<script>console.log('Step: Anmeldeprozess gestartet')</script>";

        // Neues Bild-Captcha pr�fen
        require_once __DIR__ . '/../website_functionalities/captcha_blanki.php';
        // Nur Absenden erlauben, wenn vorher �ber den Captcha-Button best�tigt wurde
        if (!CaptchaBlanki::passed('register')){
            if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
            $_SESSION['flash_error_register'] = 'Bitte zuerst das Captcha best�tigen.';
            $_SESSION['captcha_attempted_register'] = 1;
            $_SESSION['captcha_remaining_register'] = 0;
            
            header("Location: /#anmelden");
            exit;
        }

        // ALT: hCaptcha-Validierung (deaktiviert, nur auskommentiert belassen)
        /*
        $hcaptcha_cfg = [];
        $hcaptcha_cfg_path = __DIR__ . '/../local_secrets/hcaptcha.local.php';
        if (file_exists($hcaptcha_cfg_path)) {
            $hcaptcha_cfg = include $hcaptcha_cfg_path;
        }
        $SECRET_KEY = $hcaptcha_cfg['secret_key'] ?? '';    # replace with your secret key
        $VERIFY_URL = "https://hcaptcha.com/siteverify";
        $token = $_POST['h-captcha-response'];
        $data = array('secret'=>$SECRET_KEY,'response'=>$token,'remoteip'=>$_SERVER['REMOTE_ADDR']);
        $curlConfig = array(CURLOPT_URL=>$VERIFY_URL,CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_POSTFIELDS=>$data);
        $ch = curl_init(); curl_setopt_array($ch, $curlConfig); $response = curl_exec($ch); curl_close($ch);
        $responseData = json_decode($response);
        $captchaOk = $responseData && !empty($responseData->success);
        */

        // Neues Bild-Captcha ersetzt die hCaptcha-Validierung
        $captchaOk = true;

        if($captchaOk){
			echo "<script>console.log('Step: reCAPTCHA response is valid')</script>";

			// SICHERHEIT: (int)-Cast schliesst SQL-Injection ueber dieses Feld, das ansonsten roh in
			// mehreren Roh-SQL-Strings weiter unten landet (z.B. $sqlPhase/$sqlWarteliste) - dieses
			// Formular ist oeffentlich und braucht KEINEN Login, war also ohne Cast durch jede/n
			// unauthentifiziert ausnutzbar (z.B. per UNION SELECT ueber ein manipuliertes POST-Feld).
			$TurnierID = (int)$_POST['TurnierID']; //die �bergebene TurnierID benutzen und nicht die aus variables.php

			//SONDERFALL: WARTELISTE
				echo "<script>console.log('Step: WARTELISTE - Aktuelle Turnierphase herausfinden')</script>";
				//Aktuelle Turnierphase herausfinden - erstmal ID
				$sqlPhase = 'SELECT * FROM `Turnier_Main` WHERE id = '. $TurnierID .' ORDER BY ID';
				$resultPhase = $conn->query($sqlPhase);
				while ($rowPhase = $resultPhase->fetch_assoc()) {
					$turnier_phase_ID = $rowPhase['fk_turnier_phase'];
					$turnier_name = (string) ($rowPhase['name'] ?? '');
        }
				//Falls Turnierphase = Warteliste -> Teams in entsprechende Warteliste einf�gen
				//Warteliste finden
				echo "<script>console.log('Step: WARTELISTE - Warteliste finden')</script>";
				if($turnier_phase_ID==12){
					$warteliste_ID = 6; //Auffangbecken
					$sqlWarteliste = 'SELECT * FROM `Turnier_Warteliste` WHERE fk_turnier = '. $TurnierID .' ORDER BY ID';
					$resultWarteliste = $conn->query($sqlWarteliste);
					while ($rowWarteliste = $resultWarteliste->fetch_assoc()) {
						$warteliste_ID = $rowWarteliste['id'];
					}

					$bn = "unknown";
					$sql = "INSERT INTO Turnier_Team (fk_warteliste, name, kuerzel, password, mail, woher_erfahren) VALUES (?, ?, ?, ?, ?, ?)";
					$teamID = myDb_execute($conn, $TurnierID, $bn, "edit_teams.php",$sql, array($warteliste_ID, $_POST['Teamname'], $_POST['Kuerzel'], $_POST['Passwort'], $_POST['Mail'], $_POST['woher_erfahren']));
				}
			else{
				$bn = "unknown";
				$sql = "INSERT INTO Turnier_Team (fk_turnier, name, kuerzel, password, mail, woher_erfahren) VALUES (?, ?, ?, ?, ?, ?)";
				$teamID = myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 2",$sql, array($TurnierID, $_POST['Teamname'], $_POST['Kuerzel'], $_POST['Passwort'], $_POST['Mail'], $_POST['woher_erfahren']));
			}
			
			echo "<script>console.log('Step: SQL vorbereiten')</script>";
			$sql = "INSERT INTO Turnier_Spieler_in (fk_team, name, telefonnummer) VALUES (?, ?, ?)";
			echo "<script>console.log('Step: SQL ausf�hren')</script>";
			myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 3",$sql, array($teamID, $_POST['Spieler1'], $_POST['tel1']));
			myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 4",$sql, array($teamID, $_POST['Spieler2'], $_POST['tel2']));
			myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 5",$sql, array($teamID, $_POST['Spieler3'], $_POST['tel3']));
			

			echo "<script>console.log('Step: Text f�r beide Mails vorbereiten')</script>";
			//Text f�r beide Mails vorbereiten
			$infoVomAngemeldetenTeam = "";
			$infoVomAngemeldetenTeam .= "Teamname: " . $_POST['Teamname'] . "\r\n";
			$infoVomAngemeldetenTeam .= "Team-K�rzel: " . $_POST['Kuerzel'] . "\r\n";
			$infoVomAngemeldetenTeam .= "Team-Passwort: " . $_POST['Passwort'] . "\r\n \r\n";
			$infoVomAngemeldetenTeam .= "Spieler 1: " . $_POST['Spieler1'] . " - Telefonnummer: " . $_POST['tel1'] . " \r\n \r\n";
			$infoVomAngemeldetenTeam .= "Spieler 2: " . $_POST['Spieler2'] . " - Telefonnummer: " . $_POST['tel2'] . " \r\n \r\n";
			$infoVomAngemeldetenTeam .= "Spieler 3: " . $_POST['Spieler3'] . " - Telefonnummer: " . $_POST['tel3'] . " \r\n \r\n";

			echo "<script>console.log('Step: Einbindnen des Mail-Scripts')</script>";
			include_once '../website_functionalities/send_mail.php';

			//PER MAIL VERSENDEN
			echo "<script>console.log('Step: PER MAIL VERSENDEN')</script>";
			//an kummerkasten
			//$fromEmail = "kummerkasten@blankiball.de";
			$name = $_POST['Teamname'];
			$message = "";
			$message .= $infoVomAngemeldetenTeam;
			$message = wordwrap($message, 70, "\r\n");
			$header = 'From: Blankiball Bierball Turnier <kummerkasten@blankiball.de>' . "\r\n" .
				'Reply-To: Blankiball Bierball Turnier <kummerkasten@blankiball.de>' . "\r\n" .
				'X-Mailer: PHP/' . phpversion();
			//Verschicken
			// Benachrichtigung per SMTP (mail() geht auf dem Server nicht, es gibt kein sendmail)
			require_once __DIR__ . '/../website_functionalities/mail_transport.php';
			notify_team_registration($_POST, $TurnierID, $turnier_name ?? '', $turnier_phase_ID == 12);
			

			//an Team
			//$fromEmail = "kummerkasten@blankiball.de";
			$empfaenger = $_POST['Mail'];
			$name = $_POST['Teamname'];
			if($turnier_phase_ID==12){ // Falls Warteliste
				$message2 = "Leider sind die Plaetze des Turniers vorl�ufig voll. Dein Team wurde der Warteliste hinzugef�gt und kann eventuell noch nachr�cken. Falls Plaetze frei werden, sagen wir euch Bescheid. \r\n \r\n";
			}else{
				$message2 = "Dein Team wurde erfolgreich f�r das Blankiball-Turnier registriert! \r\n \r\n";
			}
			$message2 .= "Hier kannst du noch einmal deine Angaben �berpr�fen und hast euer Team-Passwort auch nochmal zum Abspeichern. \r\n \r\n";
			$message2 .= $infoVomAngemeldetenTeam;
			$message2 .= "Bei Fragen oder Wuenschen, schreib uns gern eine Mail!";

			// Verschicken
			$betreff = 'Der Betreff';
			//$nachricht = "Zeile 1\r\nZeile 2\r\nZeile 3";
			// Falls eine Zeile der Nachricht mehr als 70 Zeichen enth�lten k�nnte,
			// sollte wordwrap() benutzt werden
			$message2 = wordwrap($message2, 70, "\r\n");
			$header = 'From: Blankiball <kummerkasten@blankiball.de>' . "\r\n" .
				'Reply-To: Blankiball <kummerkasten@blankiball.de>' . "\r\n" .
				'X-Mailer: PHP/' . phpversion();
			mail($empfaenger, 'Deine Blankiball-Anmeldung', $message2, $header);
			
			//Beide Mails versenden
			//mail_att($team_mail, $fromEmail, "Teamregistrierung Blankiball-Turnier", $message);
			//mail_att("kummerkasten@blankiball.de", $fromEmail, "Neues Team angemeldet: ".$name, $message);

			if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
			unset($_SESSION['register_form_data'], $_SESSION['flash_error_register'], $_SESSION['captcha_attempted_register'], $_SESSION['captcha_remaining_register']);
			if (isset($_SESSION['captcha_blanki_pass']['register'])) {
				unset($_SESSION['captcha_blanki_pass']['register']);
			}
			

			echo "<script>console.log('Step: WEITERLEITUNG ZUR�CK - mit eventueller TestTurnierID')</script>";
			//WEITERLEITUNG ZUR�CK - mit eventueller TestTurnierID
			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				if($turnier_phase_ID==12){ //WARTELISTE
					header("Location: /#vielendankfuerdeineanmeldung_warteliste");
				}else{
					header("Location: /#vielendankfuerdeineanmeldung");
				}
			}else{
				if($turnier_phase_ID==12){ //WARTELISTE
					header("Location: /?test_turnier_id=$test_turnier_id#vielendankfuerdeineanmeldung_warteliste");
				}else{
					header("Location: /?test_turnier_id=$test_turnier_id#vielendankfuerdeineanmeldung");
				}
			}
		}else{
			//echo "Du Keck, du musst das Captcha ausf�llen, damit dein Team angemeldet wird. F�r die Dummheit designen wir dir die Seite hier nichtmal sch�n. Klicke einfach auf Zur�ck in deinem Browser und probiere es noch einmal...";
			echo '
				<!DOCTYPE html>
				<html lang="de">
				<head>
					<meta charset="UTF-8">
					<meta name="viewport" content="width=device-width, initial-scale=1.0">
					<title>Fehlermeldung</title>
					<style>
						body {
							display: flex;
							justify-content: center;
							align-items: center;
							height: 100vh;
							margin: 0;
							background-color: #f0f0f0;
							font-family: Arial, sans-serif;
						}
						.message {
							text-align: center;
							max-width: 600px;
							padding: 20px;
							background-color: #fff;
							box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
							border-radius: 10px;
						}
						.message h1 {
							font-size: 2em;
							margin-bottom: 20px;
						}
						.message p {
							font-size: 1.2em;
						}
					</style>
				</head>
				<body>
					<div class="message">
						<h1>Du Keck!</h1>
						<p>Du musst das Captcha ausf�llen, damit dein Team angemeldet wird. F�r die Dummheit designen wir dir die Seite hier nichtmal sch�n. Klicke einfach auf Zur�ck in deinem Browser und probiere es noch einmal...</p>
					</div>
				</body>
				</html>';
		}

	}else { //Alles was nicht Team registrieren ist braucht Login
		$TurnierID = $_POST['TurnierID'];
		$teamId = $_POST['Team_zum_abmelden'];

		//LOGIN
		include_once 'login_interface.php';
		$bn = $_POST['bn'];
		$pw = $_POST['pw'];

		// ====================================================================
		// RECHTE-AUDIT: TEAMS BEARBEITEN NUR NOCH ÜBER DAS "teams"-FLAG (Turniermaster)
		// ====================================================================
		// Kein Admin/Co-Admin-Shortcut mehr - Admin/Co-Admin haben das teams-Flag
		// in der Rollentabelle ohnehin gesetzt und sind damit weiterhin berechtigt.
		$successfulLogin = 0; //false
		$rollenInfoTeams = getUserRollenInfo($conn, $bn, $pw);
		if ($rollenInfoTeams !== null && $rollenInfoTeams['flags']['teams']) {
			$successfulLogin = 1;
		}
		// "Teams generieren" (nur Testturniere, siehe unten) ist bewusst breiter als der Rest dieser
		// Datei: jede Person mit backstage-Flag (Admin, Co-Admin, Turniermaster, Backstage-Zugang) darf
		// das, nicht erst ab dem engeren teams-Flag - siehe index.php, Menü-Punkt "Teams generieren".
		$darfTeamsGenerieren = $rollenInfoTeams !== null && $rollenInfoTeams['flags']['backstage'];
		//Teams
		//TODO: Team-Login hab ich erstmal rausgenommwen weil braucht es eigentlich nicht - riskant
		//FALL: Team-Login -> Bearbeitungsrechte nur f�r eigene Begegnungen
		/*$teamListeFuerTurnier = getTeamsListeFuerTurnier($conn, $TurnierID);
		$successfulLogin = 0; //false
		while ($row = $teamListeFuerTurnier->fetch_assoc()) {
			if(
				$row['kuerzel'] = $bn and
				$row['password'] == $pw and
				$row['id'] == $teamId and
				$row['bearbeitungsrechte'] == 1
			){
				$successfulLogin = 2;
			}
		}*/
	
		
		
		if($action == 'Abmelden'){
			if($teamId == "auffangbeckenfueralledienichtcheckendassmanhierwasausw�hlenmuss"){
				$message = "Du musst schon ein Team ausw�hlen du Keck";
				//echo "<script type='text/javascript'>alert('$message');</script>";
			}else{
				//LOGIN �BERPR�FEN
				if ($successfulLogin == 0){ //fehlerhafter Login
					$message = "Login leider nicht erfolgreich!";
					//echo "<script type='text/javascript'>alert('$message');</script>";
				}else if($successfulLogin == 1 || $successfulLogin == 2){ //Account-Login oder Team-Login && Spiel geh�rt zu Team
					//$sql = "DELETE FROM Spieler WHERE fk_team = ?";
					//myDb_execute($conn, $TurnierID, $bn, "edit_teams.php x",$sql, array($teamId));
	
					//$sql = "DELETE FROM Team WHERE id = ?";
					$sql = "UPDATE Turnier_Team SET geloescht = 1 WHERE id = ?";
					myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 6",$sql, array($teamId));
					
					$message = "Deine Abmeldung war erfolgreich!";
					//echo "<script type='text/javascript'>alert('$message');</script>";
	
					//echo "<script>console.log('Das Team wurde erfolgreich abgemeldet. $successfulLogin')</script>";
				}else{ //Team-Login
					//echo "<script>console.log('Das Team wurde nicht abgemeldet.')</script>";
					$message = "Falsche Login-Daten! Das Team wurde nicht abgemeldet..";
					//echo "<script type='text/javascript'>alert('$message');</script>";
				}
			}

			//WEITERLEITUNG ZUR�CK - mit eventueller TestTurnierID
			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#backstage_teams_bearbeiten");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#backstage_teams_bearbeiten");
			}

		// ====================================================================
		// RECHTE-AUDIT-FIX: change_group/rechte_weg/rechte_geben hatten BISHER
		// GAR KEINE Rechte-Prüfung (echte Sicherheitslücke - jeder x-beliebige
		// POST-Request konnte ohne gültigen Login Gruppen ändern oder
		// Bearbeitungsrechte wegnehmen/geben). Jetzt ebenfalls über
		// $successfulLogin (= teams-Flag, s.o.) abgesichert - doppelte Prüfung
		// wie überall: der Button ist im UI nur bei $rechteFlags['teams']
		// sichtbar, UND das Backend prüft hier zusätzlich unabhängig nach.
		// Außerdem war "rechte_geben" bisher ein Kopierfehler von "rechte_weg"
		// und setzte bearbeitungsrechte fälschlich auch auf 0 statt auf 1.
		// ====================================================================
		}else if($action == 'change_group'){
			if ($successfulLogin == 1) {
				$teamId = $_POST['team'];
				$gruppeId = $_POST['gruppe'];
				$sql = "UPDATE Turnier_Team SET fk_gruppe = ? WHERE id = ?";
				myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 7",$sql, array($gruppeId, $teamId));
			}

			//WEITERLEITUNG ZUR�CK - mit eventueller TestTurnierID
			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#backstage_teams_bearbeiten");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#backstage_teams_bearbeiten");
			}

		// ====================================================================
		// WARTELISTE: TEAM FREIGEBEN - schiebt ein Team von der Warteliste ins
		// Turnier (fk_turnier setzen, Warteliste-Zuordnung loesen). Nur mit
		// teams-Flag, identisch zu den uebrigen Team-Aktionen dieser Datei.
		// ====================================================================
		}else if($action == 'Warteliste_Freigeben'){
			if ($successfulLogin == 1) {
				$teamId = (int)$_POST['team'];
				$zielTurnierId = (int)$TurnierID;
				$sql = "UPDATE Turnier_Team SET fk_turnier = ?, fk_warteliste = NULL WHERE id = ? AND fk_warteliste IS NOT NULL";
				myDb_execute($conn, $TurnierID, $bn, "edit_teams.php Warteliste_Freigeben",$sql, array($zielTurnierId, $teamId));
				$_SESSION['flash_success'] = 'Team wurde von der Warteliste ins Turnier aufgenommen.';
			}

			$test_turnier_id = $_GET['test_turnier_id'] ?? null;
			if($test_turnier_id==NULL){
				header("Location: /#backstage_warteliste");
			}else{
				header("Location: /?test_turnier_id=" . (int)$test_turnier_id . "#backstage_warteliste");
			}

		}else if($action == 'rechte_weg'){
			if ($successfulLogin == 1) {
				$teamId = $_POST['team'];
				$sql = "UPDATE Turnier_Team SET bearbeitungsrechte = 0 WHERE id = ?";
				myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 8",$sql, array($teamId));
			}

			//WEITERLEITUNG ZUR�CK - mit eventueller TestTurnierID
			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#backstage_teams_bearbeiten");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#backstage_teams_bearbeiten");
			}

		}else if($action == 'rechte_geben'){
			if ($successfulLogin == 1) {
				$teamId = $_POST['team'];
				$sql = "UPDATE Turnier_Team SET bearbeitungsrechte = 1 WHERE id = ?";
				myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 9",$sql, array($teamId));
			}

			//WEITERLEITUNG ZUR�CK - mit eventueller TestTurnierID
			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#backstage_teams_bearbeiten");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#backstage_teams_bearbeiten");
			}

		// ====================================================================
		// NEU: TEAMNAME UND SPIELERNAMEN INLINE BEARBEITEN (Teil des Teams-
		// bearbeiten-Neubaus) - Turniermaster (teams-Flag) darf laut Vorgabe auch
		// Teamnamen und einzelne Spielernamen im Freitext ändern.
		// ====================================================================
		}else if($action == 'Team_Name_Aendern'){
			if ($successfulLogin == 1) {
				$teamId = $_POST['team'];
				$neuerTeamname = trim($_POST['neuer_teamname']);
				if ($neuerTeamname !== '') {
					$sql = "UPDATE Turnier_Team SET name = ? WHERE id = ?";
					myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 10",$sql, array($neuerTeamname, $teamId));
				}
			}

			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#backstage_teams_bearbeiten");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#backstage_teams_bearbeiten");
			}

		}else if($action == 'Spieler_Name_Aendern'){
			if ($successfulLogin == 1) {
				$spielerId = $_POST['spieler'];
				$neuerSpielername = trim($_POST['neuer_spielername']);
				if ($neuerSpielername !== '') {
					// fk_team gehört zum aktuellen Turnier gehört mit prüfen, damit nicht per
					// manipulierter spieler-id ein Spieler eines fremden Turniers geändert werden kann.
					$sql = "UPDATE Turnier_Spieler_in SET name = ? WHERE id = ? AND fk_team IN (SELECT id FROM Turnier_Team WHERE fk_turnier = ?)";
					myDb_execute($conn, $TurnierID, $bn, "edit_teams.php 11",$sql, array($neuerSpielername, $spielerId, $TurnierID));
				}
			}

			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#backstage_teams_bearbeiten");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#backstage_teams_bearbeiten");
			}

		// ====================================================================================
		// TEAMS IN GRUPPEN EINSORTIEREN: GESAMMELTE BATCH-ÄNDERUNG (ein Klick statt pro Team einzeln)
		// ====================================================================================
		// $_POST['gruppe'] ist ein Array team_id => gruppe_id (leerer String = "keine Gruppe" -> NULL).
		// "AND fk_turnier = ?" pro Update ist ein Sicherheitsnetz, damit über manipulierte team_ids
		// nicht Teams eines fremden Turniers verändert werden können.
		}else if($action == 'Teams_Gruppen_Batch_Aendern'){
			if ($successfulLogin == 1) {
				$gruppenZuweisungen = (isset($_POST['gruppe']) && is_array($_POST['gruppe'])) ? $_POST['gruppe'] : [];
				foreach ($gruppenZuweisungen as $tgTeamIdRaw => $tgGruppeIdRaw) {
					$tgTeamId = (int)$tgTeamIdRaw;
					if ($tgGruppeIdRaw === '') {
						$sqlTgBatch = "UPDATE Turnier_Team SET fk_gruppe = NULL WHERE id = ? AND fk_turnier = ?";
						myDb_execute($conn, $TurnierID, $bn, "edit_teams.php Teams_Gruppen_Batch_Aendern", $sqlTgBatch, array($tgTeamId, $TurnierID));
					} else {
						$tgGruppeId = (int)$tgGruppeIdRaw;
						$sqlTgBatch = "UPDATE Turnier_Team SET fk_gruppe = ? WHERE id = ? AND fk_turnier = ?";
						myDb_execute($conn, $TurnierID, $bn, "edit_teams.php Teams_Gruppen_Batch_Aendern", $sqlTgBatch, array($tgGruppeId, $tgTeamId, $TurnierID));
					}
				}
			}

			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#backstage_teams_gruppen_einsortieren");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#backstage_teams_gruppen_einsortieren");
			}

		// ====================================================================================
		// TEAMS GENERIEREN: NUR FÜR TESTTURNIERE (type=2) - LEGT N TESTTEAMS INKL. SPIELER AN
		// ====================================================================================
		// Sicherheitsnetz unabhängig von der UI-Sichtbarkeit: bevor irgendetwas eingefügt wird, wird
		// hier noch einmal serverseitig geprüft, dass $TurnierID tatsächlich zu einem Testturnier
		// gehört. Damit kann diese Funktion (auch bei manipulierten Requests) niemals versehentlich
		// Teams im echten, laufenden Turnier anlegen. Kürzel und Passwort sind bewusst identisch
		// (z.B. "T5"/"T5"), damit einzelne Team-Logins beim Testen leicht nachvollzogen werden können.
		}else if($action == 'Teams_Generieren'){
			if ($darfTeamsGenerieren) {
				$sqlTypCheck = "SELECT type FROM Turnier_Main WHERE id = ?";
				$stmtTypCheck = $conn->prepare($sqlTypCheck);
				$stmtTypCheck->bind_param("i", $TurnierID);
				$stmtTypCheck->execute();
				$rowTypCheck = $stmtTypCheck->get_result()->fetch_assoc();

				if ($rowTypCheck !== null && (int)$rowTypCheck['type'] === 2) {
					$anzahlTestteams = max(1, min(100, (int)$_POST['anzahl_testteams']));

					$vornamenPool = ['Anna','Ben','Clara','David','Emma','Felix','Greta','Hannes','Ida','Jan','Klara','Leon','Mia','Noah','Olivia','Paul','Quirin','Rosa','Simon','Tim'];
					$nachnamenPool = ['Bauer','Fischer','Huber','Klein','Lang','Meyer','Neumann','Otto','Peters','Richter','Schmidt','Schulz','Vogel','Wagner','Weber','Winter','Wolf','Zimmermann'];

					// Höchstes bereits vorhandenes "T<n>"-Kürzel in diesem Turnier ermitteln, damit die
					// Funktion mehrfach ausführbar ist, ohne Kürzel-Kollisionen zu erzeugen.
					$sqlMaxT = "SELECT kuerzel FROM Turnier_Team WHERE fk_turnier = ? AND kuerzel REGEXP '^T[0-9]+$'";
					$stmtMaxT = $conn->prepare($sqlMaxT);
					$stmtMaxT->bind_param("i", $TurnierID);
					$stmtMaxT->execute();
					$resMaxT = $stmtMaxT->get_result();
					$maxT = 0;
					while ($rowMaxT = $resMaxT->fetch_assoc()) {
						$n = (int)substr($rowMaxT['kuerzel'], 1);
						if ($n > $maxT) { $maxT = $n; }
					}

					for ($i = 1; $i <= $anzahlTestteams; $i++) {
						$nummer = $maxT + $i;
						$kuerzel = "T$nummer";
						$teamname = "Testteam $nummer";
						// fk_gruppe wird bewusst explizit auf NULL gesetzt (nicht einfach weggelassen) -
						// damit generierte Teams garantiert ungruppiert starten, unabhaengig davon, ob
						// die Spalte in der DB zufaellig einen anderen Default-Wert haette.
						$sqlInsertTeam = "INSERT INTO Turnier_Team (fk_turnier, name, kuerzel, password, mail, woher_erfahren, bearbeitungsrechte, fk_gruppe) VALUES (?, ?, ?, ?, '', 'Automatisch generiertes Testteam', 1, NULL)";
						$teamId = myDb_execute($conn, $TurnierID, $bn, "edit_teams.php Teams_Generieren", $sqlInsertTeam, array($TurnierID, $teamname, $kuerzel, $kuerzel));

						for ($s = 1; $s <= 3; $s++) {
							$spielername = $vornamenPool[array_rand($vornamenPool)] . ' ' . $nachnamenPool[array_rand($nachnamenPool)];
							$telefonnummer = '0151' . str_pad((string)random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
							$sqlInsertSpieler = "INSERT INTO Turnier_Spieler_in (fk_team, name, telefonnummer) VALUES (?, ?, ?)";
							myDb_execute($conn, $TurnierID, $bn, "edit_teams.php Teams_Generieren Spieler", $sqlInsertSpieler, array($teamId, $spielername, $telefonnummer));
						}
					}

					if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
					$_SESSION['flash_success'] = "$anzahlTestteams Testteam(s) erfolgreich generiert.";
				}
			}

			// Nach dem Generieren zur oeffentlichen Teamliste weiterleiten, damit man die neu
			// angelegten Teams direkt zwischen den echten/anderen Teams sieht.
			$test_turnier_id = $_GET['test_turnier_id'];
			if($test_turnier_id==NULL){
				header("Location: /#teams");
			}else{
				header("Location: /?test_turnier_id=$test_turnier_id#teams");
			}

		}


	}
	
?> 
