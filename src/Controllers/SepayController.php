<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\SepayService;

/**
 * SepayController — Betaalterminal integratie via WECR
 */
class SepayController extends Controller
{
    private SepayService $service;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->service = new SepayService();
    }

    // ── Settings ──────────────────────────────────────────────────────

    public function getSettings(): Response
    {
        $this->requirePermission('sepay', 'getSettings');
        try {
            $settings = $this->service->getSettings();
            return $this->success($settings);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay getSettings error', $e);
        }
    }

    public function updateSettings(): Response
    {
        $this->requirePermission('sepay', 'updateSettings');
        try {
            $data = $this->request->getJson();
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    \GaragePro\Services\SepayService::SETTINGS_FIELDS
                )
            ) {
                return $unknownError;
            }
            $settings = $this->service->updateSettings($data);
            return $this->success($settings);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay updateSettings error', $e);
        }
    }

    // ── Key Generation ────────────────────────────────────────────────

    public function generateKeys(): Response
    {
        $this->requirePermission('sepay', 'generateKeys');
        try {
            $result = $this->service->generateKeyPair();
            return $this->success($result);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay generateKeys error', $e);
        }
    }

    // ── Transactions ──────────────────────────────────────────────────

    public function startPayment(): Response
    {
        $this->requirePermission('sepay', 'startPayment');
        try {
            $data = $this->request->getJson();

            if (empty($data['amount']) || $data['amount'] <= 0) {
                return $this->error('Ongeldig bedrag', 'VALIDATION_ERROR', [], 422);
            }

            $result = $this->service->startTransaction(
                (float) $data['amount'],
                $data['factuur_id'] ?? null,
                isset($data['werkorder_id']) ? (int) $data['werkorder_id'] : null,
                $data['merchant_ref'] ?? null
            );

            return $this->success($result);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay startPayment error', $e);
        }
    }

    public function getStatus(): Response
    {
        $this->requirePermission('sepay', 'getStatus');
        try {
            $ref = $this->request->getParam('ref');
            if (!$ref) {
                return $this->error('Referentie ontbreekt', 'VALIDATION_ERROR', [], 422);
            }
            $result = $this->service->getTransactionStatus($ref);
            return $this->success($result);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay getStatus error', $e);
        }
    }

    public function cancelPayment(): Response
    {
        $this->requirePermission('sepay', 'cancelPayment');
        try {
            $ref = $this->request->getParam('ref');
            if (!$ref) {
                return $this->error('Referentie ontbreekt', 'VALIDATION_ERROR', [], 422);
            }
            $data = $this->request->getJson();
            $force = !empty($data['force']);
            $result = $this->service->cancelTransaction($ref, $force);
            return $this->success($result);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay cancelPayment error', $e);
        }
    }

    // ── Transaction History ───────────────────────────────────────────

    public function getTransactions(): Response
    {
        $this->requirePermission('sepay', 'getTransactions');
        try {
            $factuurId = $this->request->getQuery('factuur_id');
            $werkorderId = $this->request->getQuery('werkorder_id');

            if ($factuurId || $werkorderId) {
                $transactions = $this->service->getTransactions(
                    $factuurId,
                    $werkorderId ? (int) $werkorderId : null
                );
            } else {
                $transactions = $this->service->getRecentTransactions();
            }

            return $this->success($transactions);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay getTransactions error', $e);
        }
    }

    // ── Test Connection ───────────────────────────────────────────────

    public function testConnection(): Response
    {
        $this->requirePermission('sepay', 'testConnection');
        try {
            $result = $this->service->testConnection();
            return $this->success($result);
        } catch (\Throwable $e) {
            return $this->handleInternalError('Sepay testConnection error', $e);
        }
    }
}
