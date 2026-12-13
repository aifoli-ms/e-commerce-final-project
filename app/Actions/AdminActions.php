<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 *
 * AI-assisted sections:
 * - AI wrote authorize(), reportPage(), passwordPage(), recordList(), and save().
 * - AI also added explanatory comments in plain language.
 * - These methods handle shared access checks, reports, password changes,
 *   filtered records, and saving records with image uploads.
 *
 * My contribution:
 * - Most of my 70% contribution was based on the semester labs. I modified
 *   that code to suit the requirements of Delish by Harness.
 * - I used the labs as a basis because they provided familiar examples that
 *   I could adapt for the application's admin features.
 */
declare(strict_types=1);

namespace App\Actions;

use App\Core\{Database, RateLimiter, Response, Session, View};
use App\Controllers\ContentController;
use App\Controllers\InventoryController;
use App\Controllers\SalesController;
use App\Controllers\AdminRecordsController;
use App\Services\{AdminImage};
use App\Controllers\AdminController;
use App\Controllers\CartController;
use App\Controllers\AccountController;

// Handle admin requests and check access before showing or changing store records.
final class AdminActions
{
    private bool $adminSidebar = false;
    // Connect to the database using the app settings.
    private function db(): \PDO
    {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        return Database::connect($config['database']);
    }

    // Show an admin page with the shared layout and sidebar settings.
    private function page(string $template, array $data = [], int $status = 200): Response
    {
        return new Response(
            View::render(
                'admin/' . $template,
                $data + [
                    'adminLayout' => true,
                    'adminSidebar' => $this->adminSidebar,
                    'title' => 'Delish administration',
                ],
            ),
            $status,
        );
    }

    // Show an admin error page with the given message.
    private function error(string $message, int $status): Response
    {
        return $this->page('error', ['message' => $message], $status);
    }

    // Send the browser to another page.
    private function redirect(string $path): Response
    {
        return new Response('', 303, ['Location' => $path]);
    }

    // Check that the user is an admin before running the requested action.
    private function authorize(callable $operation, bool $mutation = false): Response
    {
        if (Session::userId() === null) {
            return $this->redirect('/admin/login');
        }
        $db = $this->db();
        $records = new AdminRecordsController($db);
        $actor = $records->actor(Session::userId());
        if (!$actor || $actor['role'] !== 'admin') {
            return $this->error('Administrator access required.', 403);
        }
        $this->adminSidebar = true;
        // Check the form token before allowing an action that changes data.
        if ($mutation && !Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->error('Your form expired. Reload and try again.', 403);
        }
        try {
            return $operation($db, $records, (int) $actor['id']);
        } catch (\InvalidArgumentException $error) {
            return $this->error($error->getMessage(), 422);
        } catch (\DomainException) {
            return $this->error('Administrator access required.', 403);
        }
    }

    // Read the requested page number and limit it to 100,000.
    private function pageNumber(): int
    {
        return isset($_GET['page']) ? min(100000, AdminController::id($_GET['page'])) : 1;
    }

    // Check which type of record the admin wants to manage.
    private function kind(): string
    {
        $kind = $_GET['kind'] ?? ($_POST['kind'] ?? null);
        if (!is_string($kind) || !in_array($kind, ['category', 'product', 'variant', 'zone', 'location'], true)) {
            throw new \InvalidArgumentException('Choose a valid management section.');
        }
        return $kind;
    }

    // Show the admin sign-in form.
    public function loginForm(): Response
    {
        return $this->loginPage();
    }

    // Show the sign-in form with any error and the entered email address.
    private function loginPage(?string $error = null, string $email = '', int $status = 200): Response
    {
        return $this->page(
            'login',
            [
                'title' => 'Admin sign in | Delish',
                'error' => $error,
                'email' => substr($email, 0, 254),
            ],
            $status,
        );
    }

    // Check admin access, then use the shared account sign-out process.
    public function logout(): Response
    {
        return $this->authorize(static fn() => (new AccountActions())->logout(), true);
    }

    // Check the sign-in details and only allow users with the admin role.
    public function login(): Response
    {
        if (!Session::validCsrf($_POST['csrf'] ?? null)) {
            return $this->error('Your form expired. Reload and try again.', 403);
        }
        // Prepare the email before checking the sign-in limits.
        $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
        // Allow up to 20 attempts per IP address and 10 per email in 15 minutes.
        if (
            !RateLimiter::allow('admin-login-ip', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 20) ||
            !RateLimiter::allow('admin-login-email', $email, 10)
        ) {
            return $this->loginPage('Too many attempts. Try again in 15 minutes.', $email, 429);
        }
        try {
            $db = $this->db();
            $auth = new AccountController($db);
            $id = $auth->login($_POST);
            $actor = (new AdminRecordsController($db))->actor($id);
            if (!$actor || $actor['role'] !== 'admin') {
                throw new \InvalidArgumentException('Email or password is incorrect.');
            }
            // Create a new random cart token and combine the guest and account carts.
            $token = bin2hex(random_bytes(32));
            $adjusted = (new CartController($db))->merge(Session::cartToken(), $id, $token);
            Session::login($id, $auth->sessionVersion);
            Session::cartCookie($token);
            Session::flash(
                $adjusted
                    ? 'Signed in. Cart quantities were adjusted to current stock.'
                    : 'Signed in to administration.',
            );
            return $this->redirect('/admin');
        } catch (\InvalidArgumentException $error) {
            return $this->loginPage($error->getMessage(), $email, 422);
        }
    }

    // Show the dashboard with report totals and recent orders.
    public function dashboard(): Response
    {
        return $this->reportPage(true);
    }

    // Show the full report for the selected dates.
    public function reports(): Response
    {
        return $this->reportPage(false);
    }

    // Load the report data used by the dashboard and reports page.
    private function reportPage(bool $overview): Response
    {
        return $this->authorize(function ($db, $records) use ($overview): Response {
            $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
            // Use the start of this year and today when no report dates are supplied.
            $from = $this->reportDate($_GET['from'] ?? $today->modify('first day of January')->format('Y-m-d'));
            $to = $this->reportDate($_GET['to'] ?? $today->format('Y-m-d'));
            if ($from > $to || $from->diff($to)->days > 1830) {
                throw new \InvalidArgumentException('Choose an ordered date range of up to five years.');
            }
            // Include the whole end date by using the next day as the cutoff.
            $report = (new SalesController($db))->report(
                $from->format('Y-m-d'),
                $to->modify('+1 day')->format('Y-m-d'),
                $overview ? null : $this->pageNumber(),
            );
            $data = [
                'report' => $report,
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ];
            if (!$overview) {
                return $this->page('report', $data);
            }
            return $this->page(
                'dashboard',
                $data + [
                    'counts' => $records->dashboard(),
                    'recentOrders' => array_slice($records->orders(null, '', 1)['rows'], 0, 5),
                ],
            );
        });
    }

    // Check that the date is real and written in year-month-day format.
    private function reportDate(mixed $value): \DateTimeImmutable
    {
        $date =
            is_string($value) && preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'))
                : false;
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Choose valid report dates.');
        }
        return $date;
    }

    // Show the product list.
    public function products(): Response
    {
        return $this->recordList('product');
    }

    // Show the category list.
    public function categories(): Response
    {
        return $this->recordList('category');
    }

    // Show product variants and their stock information.
    public function inventory(): Response
    {
        return $this->recordList('variant');
    }

    // Show stock changes, optionally for one product variant.
    public function inventoryHistory(): Response
    {
        return $this->authorize(function ($db): Response {
            $variant = isset($_GET['variant']) ? AdminController::id($_GET['variant']) : null;
            $page = $this->pageNumber();
            return $this->page('inventory-log', [
                'holds' => false,
                'rows' => (new InventoryController($db))->history($variant, $page),
                'variant' => $variant,
                'page' => $page,
            ]);
        });
    }

    // Show stock reservations.
    public function inventoryHolds(): Response
    {
        return $this->authorize(function ($db): Response {
            $page = $this->pageNumber();
            return $this->page('inventory-log', [
                'holds' => true,
                'rows' => (new InventoryController($db))->holds($page),
                'variant' => null,
                'page' => $page,
            ]);
        });
    }

    // Show the delivery locations.
    public function locations(): Response
    {
        return $this->recordList('location');
    }

    // Show the delivery zones.
    public function zones(): Response
    {
        return $this->recordList('zone');
    }

    // Adjust stock using the submitted quantity change and reason.
    public function stock(): Response
    {
        return $this->authorize(function ($db, $records, $actor): Response {
            (new AdminController($db, $actor))->adjustStock(
                AdminController::id($_POST['id'] ?? null),
                $_POST['change'] ?? null,
                $_POST['reason'] ?? null,
            );
            Session::flash('Stock adjusted.');
            return $this->redirect('/admin/inventory');
        }, true);
    }

    // Show the searchable payments list.
    public function paymentsIndex(): Response
    {
        return $this->operationsPage('payments');
    }

    // Show the searchable customer list.
    public function customers(): Response
    {
        return $this->operationsPage('customers');
    }

    // Show one customer and their order history.
    public function customer(string $id): Response
    {
        return $this->authorize(function ($db) use ($id): Response {
            $id = AdminController::id($id);
            $customer = (new SalesController($db))->customer($id);
            if (!$customer) {
                return $this->error('Customer unavailable.', 404);
            }
            return $this->page('customer', [
                'customer' => $customer,
                'history' => (new \App\Controllers\OrderController($db))->customerOrders($id, '', $this->pageNumber()),
            ]);
        });
    }

    // Load a page of payment or customer records using the search text.
    private function operationsPage(string $type): Response
    {
        return $this->authorize(function ($db) use ($type): Response {
            $operations = new SalesController($db);
            $page = $this->pageNumber();
            $search = AdminController::text($_GET['q'] ?? '', 254, 'search', false) ?? '';
            $rows = match ($type) {
                'payments' => $operations->payments($search, $page),
                'customers' => $operations->customers($search, $page),
            };
            $pageSize = $type === 'customers' ? SalesController::CUSTOMER_PAGE_SIZE : 50;
            // Use the extra row to check whether another page is available.
            $more = count($rows) > $pageSize;
            return $this->page('operations', [
                'type' => $type,
                'rows' => $more ? array_slice($rows, 0, $pageSize) : $rows,
                'page' => $page,
                'more' => $more,
                'search' => $search,
            ]);
        });
    }

    // Show the admin password form.
    public function password(): Response
    {
        return $this->passwordPage(false);
    }

    // Process a submitted password change.
    public function changePassword(): Response
    {
        return $this->passwordPage(true);
    }

    // Show the password form or save a new password when requested.
    private function passwordPage(bool $save): Response
    {
        return $this->authorize(function ($db, $records, $actor) use ($save): Response {
            $error = null;
            if ($save) {
                if (!RateLimiter::allow('admin-password', (string) $actor, 10)) {
                    return $this->error('Too many attempts. Try again in 15 minutes.', 429);
                }
                try {
                    // Save the password change and its audit record together.
                    $db->beginTransaction();
                    // Lock the account record and check that the user is still an admin.
                    $account = $records->actor($actor, true);
                    if (($account['role'] ?? null) !== 'admin') {
                        throw new \DomainException('Administrator access required.');
                    }
                    $version = (new AccountController($db))->changePassword($actor, $account['email'], $_POST);
                    $records->audit($actor, 'change_password', 'account', $actor, []);
                    $db->commit();
                    // Keep this browser signed in using the new session version.
                    Session::login($actor, $version);
                    Session::flash('Password changed. Other sessions were signed out.');
                    return $this->redirect('/admin/password');
                } catch (\Throwable $failure) {
                    if ($db->inTransaction()) {
                        // Undo unfinished database changes if the password update fails.
                        $db->rollBack();
                    }
                    if (!($failure instanceof \InvalidArgumentException)) {
                        throw $failure;
                    }
                    $error = $failure->getMessage();
                }
            }
            return $this->page('password', ['error' => $error], $error === null ? 200 : 422);
        }, $save);
    }

    // Show the business settings form.
    public function settings(): Response
    {
        return $this->authorize(
            fn($db) => $this->settingsPage(new ContentController($db)),
        );
    }

    // Save, publish, or unpublish the business content.
    public function saveSettings(): Response
    {
        return $this->authorize(function ($db, $records, $actor) {
            $content = new ContentController($db);
            $action = $_POST['action'] ?? '';
            if (!is_string($action)) {
                return $this->error('Choose a valid settings action.', 422);
            }
            try {
                $content->save('business', $_POST, $action, $actor);
            } catch (\InvalidArgumentException $error) {
                return $this->settingsPage($content, $_POST, $error->getMessage());
            }
            Session::flash(
                match ($action) {
                    'publish' => 'Storefront content published.',
                    'unpublish' => 'Custom storefront content unpublished.',
                    default => 'Draft saved.',
                },
            );
            return $this->redirect('/admin/settings');
        }, true);
    }

    // Show submitted settings after an error, or load the saved draft.
    private function settingsPage(
        ContentController $content,
        ?array $input = null,
        ?string $error = null,
    ): Response {
        $row = $content->sections()['business'] ?? [];
        return $this->page(
            'settings',
            [
                'title' => 'Business settings',
                'error' => $error,
                'input' => $input ?? json_decode($row['draft'] ?? '{}', true, 512, JSON_THROW_ON_ERROR),
                'publishedAt' => $row['published_at'] ?? null,
            ],
            $error === null ? 200 : 422,
        );
    }

    // Show the list for the requested type of record.
    public function records(): Response
    {
        return $this->recordList();
    }

    // Show the variants belonging to one product.
    public function productVariants(string $id): Response
    {
        return $this->recordList('variant', $id);
    }

    // Load records using the selected search and filter options.
    private function recordList(?string $type = null, ?string $productId = null): Response
    {
        return $this->authorize(function ($db, $records) use ($type, $productId): Response {
            $kind = $type ?? $this->kind();
            $page = $this->pageNumber();
            $options = [
                'search' => AdminController::text($_GET['q'] ?? '', 180, 'search', false) ?? '',
                'category' => ($_GET['category'] ?? '') === '' ? null : AdminController::id($_GET['category']),
                'product' =>
                    ($productId ?? ($_GET['product'] ?? '')) === ''
                        ? null
                        : AdminController::id($productId ?? $_GET['product']),
                'availability' => $_GET['availability'] ?? '',
            ];
            if (
                !in_array($options['availability'], ['', 'active', 'inactive', 'low', 'out', 'in', 'discrepancy'], true)
            ) {
                throw new \InvalidArgumentException('Choose a valid availability filter.');
            }
            return $this->page('records', [
                'kind' => $kind,
                'listing' => $records->listing($kind, $page, $options),
                'options' => $options,
                'categories' => $records->categories(),
                'products' => $records->products(),
                'numberedZones' => $kind === 'zone' ? $records->numberedZones() : [],
            ]);
        });
    }

    // Show a form for creating a record or editing an existing one.
    public function edit(?string $fixedKind = null, ?string $fixedId = null): Response
    {
        return $this->authorize(function ($db, $records) use ($fixedKind, $fixedId): Response {
            $kind = $fixedKind ?? $this->kind();
            $rawId = $fixedId ?? ($_GET['id'] ?? null);
            $id = $rawId === null ? null : AdminController::id($rawId);
            $record = $id === null ? null : $records->row($kind, $id);
            if ($id !== null && !$record) {
                return $this->error('Record not found.', 404);
            }
            return $this->page('edit', [
                'kind' => $kind,
                'record' => $record,
                'categories' => $records->categories(),
                'products' => $records->products(),
                'numberedZones' => $kind === 'location' ? $records->numberedZones() : [],
                'selectedProduct' => $_GET['product'] ?? null,
            ]);
        });
    }

    // Save a record and handle a product image upload when provided.
    public function save(): Response
    {
        return $this->authorize(function ($db, $records, $actor): Response {
            $kind = $this->kind();
            $id = isset($_POST['id']) ? AdminController::id($_POST['id']) : null;
            $input = $_POST;
            // Only product records can receive an uploaded image here.
            $upload = $kind === 'product' ? AdminImage::store($_FILES['product_image'] ?? null) : null;
            if ($upload !== null) {
                $input['image_url'] = $upload;
            }
            try {
                (new AdminController($db, $actor))->save($kind, $id, $input);
            } catch (\Throwable $error) {
                if ($upload !== null) {
                    // Remove the new image if saving the record fails.
                    @unlink(dirname(__DIR__, 2) . '/public' . $upload);
                }
                throw $error;
            }
            Session::flash('Changes saved.');
            return $this->redirect('/admin/records?kind=' . $kind);
        }, true);
    }

    // Require confirmation before deleting an unused category.
    public function deleteCategory(): Response
    {
        return $this->authorize(function ($db, $records, $actor): Response {
            if (($_POST['confirm'] ?? null) !== 'delete') {
                throw new \InvalidArgumentException('Confirm category deletion using the checkbox.');
            }
            (new AdminController($db, $actor))->deleteCategory(
                AdminController::id($_POST['id'] ?? null),
                $_POST['version'] ?? null,
            );
            Session::flash('Unused category deleted.');
            return $this->redirect('/admin/records?kind=category');
        }, true);
    }

    // Require confirmation before deleting a delivery location.
    public function deleteLocation(): Response
    {
        return $this->authorize(function ($db, $records, $actor): Response {
            if (($_POST['confirm'] ?? null) !== 'delete') {
                throw new \InvalidArgumentException('Confirm deletion of this delivery location.');
            }
            (new AdminController($db, $actor))->deleteLocation(
                AdminController::id($_POST['id'] ?? null),
                $_POST['version'] ?? null,
            );
            Session::flash('Delivery location deleted.');
            return $this->redirect('/admin/records?kind=location');
        }, true);
    }

    // Show orders that match the selected status and search text.
    public function orders(): Response
    {
        return $this->authorize(function ($db, $records): Response {
            $status = $_GET['status'] ?? '';
            if (!is_string($status) || ($status !== '' && !in_array($status, AdminController::ORDER_STATUSES, true))) {
                throw new \InvalidArgumentException('Choose a valid order status.');
            }
            $search = AdminController::text($_GET['q'] ?? '', 254, 'reference or email', false) ?? '';
            return $this->page('orders', [
                'listing' => $records->orders($status === '' ? null : $status, $search, $this->pageNumber()),
                'status' => $status,
                'search' => $search,
            ]);
        });
    }

    // Show one order, its payments, its history, and the allowed status changes.
    public function order(?string $fixedId = null): Response
    {
        return $this->authorize(function ($db, $records) use ($fixedId): Response {
            $id = AdminController::id($fixedId ?? ($_GET['id'] ?? null));
            $order = $records->order($id);
            if (!$order) {
                return $this->error('Order not found.', 404);
            }
            $payments = $records->payments($id);
            return $this->page('order', [
                'order' => $order,
                'items' => $records->orderItems($id),
                'payments' => $payments,
                'history' => $records->history($id),
                'transitions' => AdminController::transitions($order, $payments),
            ]);
        });
    }

    // Request an order status change with the submitted details.
    public function transition(): Response
    {
        return $this->authorize(function ($db, $records, $actor): Response {
            $id = AdminController::id($_POST['id'] ?? null);
            (new AdminController($db, $actor))->transition(
                $id,
                $_POST['expected'] ?? null,
                $_POST['status'] ?? null,
                $_POST['reason'] ?? null,
                $_POST['collection_reference'] ?? null,
            );
            Session::flash('Order status updated.');
            return $this->redirect('/admin/order?id=' . $id);
        }, true);
    }

    // Show reviews with the selected moderation status.
    public function reviews(): Response
    {
        return $this->authorize(function ($db, $records): Response {
            $status = $_GET['status'] ?? 'pending';
            if (!is_string($status) || !in_array($status, ['pending', 'approved', 'rejected'], true)) {
                throw new \InvalidArgumentException('Invalid review filter.');
            }
            $page = $this->pageNumber();
            return $this->page('reviews', [
                'listing' => $records->reviews($status, $page),
                'status' => $status,
                'page' => $page,
            ]);
        });
    }

    // Save the requested moderation decision for a review.
    public function moderate(): Response
    {
        return $this->authorize(function ($db, $records, $actor): Response {
            (new AdminController($db, $actor))->moderate(
                AdminController::id($_POST['id'] ?? null),
                $_POST['expected'] ?? null,
                $_POST['status'] ?? null,
            );
            Session::flash('Review moderation saved.');
            return $this->redirect('/admin/reviews');
        }, true);
    }
}
