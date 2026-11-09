<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Helpers\Flash;
use App\Helpers\HttpException;
use App\Helpers\Logger;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Helpers\View;
use App\Models\Inventory;
use App\Models\MenuItem;
use InvalidArgumentException;
use Throwable;

/**
 * Admin daily stock control.
 *
 * One page manages a single service date. Saving updates only the unsold
 * balance (see Inventory::setStock) so editing a limit after orders have been
 * placed never returns sold portions to the shelf.
 */
final class InventoryController
{
    private Inventory $inventory;
    private MenuItem $items;

    public function __construct(?Inventory $inventory = null, ?MenuItem $items = null)
    {
        $this->inventory = $inventory ?? new Inventory();
        $this->items = $items ?? new MenuItem();
    }

    /** Show all active items with their stock for the selected date. */
    public function index(Request $request): Response
    {
        $date = Inventory::normaliseDate($request->query('date', date('Y-m-d')));

        return $this->renderPage($date);
    }

    /**
     * Persist the bulk stock form.
     *
     * Only ids belonging to currently active menu items are accepted, so a
     * forged form cannot create stock rows for arbitrary rows. Blank inputs are
     * left unchanged; an explicit 0 marks an item as sold out.
     */
    public function update(Request $request): Response
    {
        if (!Sanitizer::verifyRequest($request)) {
            throw new HttpException(419, 'Your session expired before the form was submitted. Please try again.');
        }

        $date = Inventory::normaliseDate($request->input('inventory_date', date('Y-m-d')));
        $rawStocks = $request->input('stocks', []);
        $rawThresholds = $request->input('thresholds', []);

        if (!is_array($rawStocks) || !is_array($rawThresholds)) {
            return $this->renderPage($date, ['form' => 'The stock form was malformed. Please try again.'], [], 422);
        }

        $activeItems = [];
        foreach ($this->items->allForAdmin($date, true) as $item) {
            $activeItems[(int) $item['id']] = $item;
        }

        $totals = [];
        $thresholds = [];
        $errors = [];

        foreach ($rawStocks as $rawId => $rawTotal) {
            $itemId = Sanitizer::int($rawId, 1);

            if ($itemId === null || !isset($activeItems[$itemId])) {
                continue;
            }

            if ($rawTotal === '' || $rawTotal === null) {
                continue;
            }

            $total = Sanitizer::int($rawTotal, 0, 100000);

            if ($total === null) {
                $errors['stocks.' . $itemId] = 'Enter a whole number from 0 to 100,000.';
                continue;
            }

            $totals[$itemId] = $total;

            $rawThreshold = $rawThresholds[$itemId] ?? null;

            if ($rawThreshold === null || $rawThreshold === '') {
                $thresholds[$itemId] = null;
                continue;
            }

            $threshold = Sanitizer::int($rawThreshold, 0, 1000);

            if ($threshold === null) {
                $errors['thresholds.' . $itemId] = 'Use a threshold from 0 to 1,000.';
                continue;
            }

            $thresholds[$itemId] = $threshold;
        }

        if ($errors !== []) {
            return $this->renderPage($date, $errors, [
                'stocks' => $rawStocks,
                'thresholds' => $rawThresholds,
            ], 422);
        }

        if ($totals === []) {
            Flash::warning('No stock values were submitted, so nothing changed.');

            return Response::redirect('/admin/inventory?date=' . rawurlencode($date));
        }

        try {
            $written = $this->inventory->bulkSetStock($date, $totals, $thresholds);
        } catch (InvalidArgumentException $exception) {
            return $this->renderPage($date, ['form' => $exception->getMessage()], [
                'stocks' => $rawStocks,
                'thresholds' => $rawThresholds,
            ], 422);
        } catch (Throwable $exception) {
            Logger::exception($exception, 'Daily inventory update failed');

            return $this->renderPage($date, [
                'form' => 'The stock levels could not be saved right now. Please try again.',
            ], [
                'stocks' => $rawStocks,
                'thresholds' => $rawThresholds,
            ], 500);
        }

        Flash::success(
            $written . ' stock ' . ($written === 1 ? 'limit was' : 'limits were')
            . ' saved for ' . date('j M Y', strtotime($date)) . '.'
        );

        return Response::redirect('/admin/inventory?date=' . rawurlencode($date));
    }

    /**
     * Render the inventory table.
     *
     * @param array<string, string> $errors Field errors keyed "stocks.{id}" / "thresholds.{id}"
     * @param array<string, mixed>  $old    Previously submitted input
     */
    private function renderPage(string $date, array $errors = [], array $old = [], int $status = 200): Response
    {
        $items = $this->items->allForAdmin($date, true);
        $summary = $this->inventory->summary($date);

        $untracked = 0;
        foreach ($items as $item) {
            if ($item['stock_remaining'] === null) {
                $untracked++;
            }
        }

        return View::page('admin.inventory_manage', [
            'date' => $date,
            'items' => $items,
            'summary' => $summary,
            'untracked' => $untracked,
            'errors' => $errors,
            'old' => $old,
        ], [
            'title' => 'Daily inventory',
            'body_class' => 'page-admin',
            'status' => $status,
        ]);
    }
}
