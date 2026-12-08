<?php
// Point d'entrée du site : tout passe par le board
// (boardSPHEA.php renvoie vers connexion.php si personne n'est connecté).
header('Location: boardSPHEA.php');
exit;
