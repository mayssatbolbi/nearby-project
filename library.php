<?php
// Database Connection
class Database {
    private $conn;

    public function __construct() {
        $host = 'localhost';
        $user = 'root'; // Update with your MySQL username
        $pass = '';     // Update with your MySQL password
        $dbname = 'bibliotheque';

        try {
            $this->conn = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $e) {
            echo "Connection failed: " . $e->getMessage();
            exit;
        }
    }

    public function getConnection() {
        return $this->conn;
    }
}

// MODELS
class LivreModel {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    public function create($titre, $auteur, $annee) {
        $sql = "INSERT INTO livres (titre, auteur, annee) VALUES (:titre, :auteur, :annee)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'titre' => $titre,
            'auteur' => $auteur,
            'annee' => $annee
        ]);
    }

    public function findById($id) {
        $sql = "SELECT * FROM livres WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateStatus($id, $est_emprunte) {
        $sql = "UPDATE livres SET est_emprunte = :est_emprunte WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'id' => $id,
            'est_emprunte' => $est_emprunte
        ]);
    }

    public function getAllAvailable() {
        $sql = "SELECT * FROM livres WHERE est_emprunte = FALSE";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAllBorrowed() {
        $sql = "SELECT * FROM livres WHERE est_emprunte = TRUE";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

class MembreModel {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    public function create($nom) {
        $sql = "INSERT INTO membres (nom) VALUES (:nom)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['nom' => $nom]);
    }

    public function findById($id) {
        $sql = "SELECT * FROM membres WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

class EmpruntModel {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    public function borrow($membre_id, $livre_id) {
        $sql = "INSERT INTO emprunts (membre_id, livre_id) VALUES (:membre_id, :livre_id)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'membre_id' => $membre_id,
            'livre_id' => $livre_id
        ]);
    }

    public function returnBook($membre_id, $livre_id) {
        $sql = "UPDATE emprunts SET date_retour = CURRENT_TIMESTAMP 
                WHERE membre_id = :membre_id AND livre_id = :livre_id AND date_retour IS NULL";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'membre_id' => $membre_id,
            'livre_id' => $livre_id
        ]);
    }
}

// VIEWS
class BibliothequeView {
    public function displayBibliotheque($dateCreation) {
        return "Bibliothèque créée le: $dateCreation\n";
    }

    public function displayBorrowResult($message) {
        return "$message\n";
    }

    public function displayAvailableBooks($livres) {
        $output = "Livres disponibles:\n";
        foreach ($livres as $livre) {
            $status = $livre['est_emprunte'] ? "Emprunté" : "Disponible";
            $output .= "Livre: {$livre['titre']} par {$livre['auteur']} ({$livre['annee']}) - $status [Créé le: {$livre['date_creation']}]\n";
        }
        return $output;
    }

    public function displayBorrowedBooks($livres) {
        $output = "Livres empruntés:\n";
        foreach ($livres as $livre) {
            $output .= "Livre: {$livre['titre']} par {$livre['auteur']} ({$livre['annee']}) - Emprunté [Créé le: {$livre['date_creation']}]\n";
        }
        return $output;
    }
}

// CONTROLLER
class BibliothequeController {
    private $livreModel;
    private $membreModel;
    private $empruntModel;
    private $view;
    private $dateCreation;

    public function __construct($db) {
        $this->livreModel = new LivreModel($db);
        $this->membreModel = new MembreModel($db);
        $this->empruntModel = new EmpruntModel($db);
        $this->view = new BibliothequeView();
        $this->dateCreation = date('Y-m-d H:i:s');
    }

    public function addLivre($titre, $auteur, $annee) {
        return $this->livreModel->create($titre, $auteur, $annee);
    }

    public function addMembre($nom) {
        return $this->membreModel->create($nom);
    }

    public function borrowLivre($membre_id, $livre_id) {
        $livre = $this->livreModel->findById($livre_id);
        if ($livre && !$livre['est_emprunte']) {
            if ($this->empruntModel->borrow($membre_id, $livre_id)) {
                $this->livreModel->updateStatus($livre_id, true);
                $membre = $this->membreModel->findById($membre_id);
                return $this->view->displayBorrowResult("Le livre '{$livre['titre']}' a été emprunté par {$membre['nom']}");
            }
        }
        return $this->view->displayBorrowResult("Le livre n'est pas disponible");
    }

    public function returnLivre($membre_id, $livre_id) {
        $livre = $this->livreModel->findById($livre_id);
        if ($this->empruntModel->returnBook($membre_id, $livre_id)) {
            $this->livreModel->updateStatus($livre_id, false);
            $membre = $this->membreModel->findById($membre_id);
            return $this->view->displayBorrowResult("Le livre '{$livre['titre']}' a été retourné par {$membre['nom']}");
        }
        return $this->view->displayBorrowResult("Erreur lors du retour du livre");
    }

    public function showAvailableBooks() {
        $livres = $this->livreModel->getAllAvailable();
        return $this->view->displayAvailableBooks($livres);
    }

    public function showBorrowedBooks() {
        $livres = $this->livreModel->getAllBorrowed();
        return $this->view->displayBorrowedBooks($livres);
    }

    public function showBibliotheque() {
        return $this->view->displayBibliotheque($this->dateCreation);
    }
}

// Usage Example
$db = new Database();
$controller = new BibliothequeController($db->getConnection());

echo $controller->showBibliotheque();

// Add books
$controller->addLivre("Le Petit Prince", "Antoine de Saint-Exupéry", 1943);
$controller->addLivre("1984", "George Orwell", 1949);

// Add members
$controller->addMembre("Alice");
$controller->addMembre("Bob");

// Borrow and return operations (using IDs 1 and 2 for simplicity)
echo $controller->borrowLivre(1, 1);
echo $controller->borrowLivre(2, 1);
echo $controller->showAvailableBooks();
echo $controller->showBorrowedBooks();
echo $controller->returnLivre(1, 1);
echo $controller->showAvailableBooks();
?>
