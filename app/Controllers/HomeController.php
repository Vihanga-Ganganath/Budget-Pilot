<?php
class HomeController extends Controller {
    public function index() {
        // If a customer is logged in, show their dynamic financial dashboard
        if (isset($_SESSION['user_id']) && ($_SESSION['user_role'] ?? '') === 'customer') {
            $this->dashboard();
            return;
        }

        // Loads the main public landing page
        $this->view('home');
    }

    public function dashboard() {
        CustomerSession::requireCustomer();
        Redirect::to('customer/dashboard');
    }
}
