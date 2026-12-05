<?php

/*
 * This file is part of SOLPARTS
 *
 * (c) SOLPARTS LLC (EDRPOU 46143031) <mail@sol.parts>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace SolParts\PayumUpc\Action;

use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\ApiAwareTrait;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\Exception\LogicException;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\GatewayAwareInterface;
use Payum\Core\GatewayAwareTrait;
use Payum\Core\Request\Cancel;
use Payum\Core\Request\Sync;
use SolParts\PayumContracts\Exception\PaymentSessionInProgressException;
use SolParts\PayumUpc\Api;
use SolParts\PayumUpc\Exception\UpcApiException;

final class CancelAction implements ActionInterface, ApiAwareInterface, GatewayAwareInterface
{
    use ApiAwareTrait;
    use GatewayAwareTrait;

    /** @var Api */
    protected $api;

    public function __construct()
    {
        $this->apiClass = Api::class;
    }

    /** @param Cancel $request */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);
        $details = ArrayObject::ensureArrayObject($request->getModel());
        // Single-stage checkout stays reconcilable; a local cancellation cannot stop its bank page.
        if (!$details['upc_initialized'] || '1' !== (string) $details['Delay']
            || \in_array($details['upc_status'], [Api::STATUS_CANCELED, Api::STATUS_REFUNDED], true)) {
            return;
        }
        try {
            $this->gateway->execute(new Sync($details));
            if (\in_array($details['upc_status'], [Api::STATUS_CANCELED, Api::STATUS_EXPIRED], true)) {
                return;
            }
            if ($details['upc_cancel_requested'] || $details['upc_capture_requested']) {
                throw new LogicException('An UPC hold operation was already submitted. Reconcile it before retrying.');
            }
            if (Api::STATUS_AUTHORIZED !== $details['upc_status']) {
                throw new LogicException('Only a confirmed UPC hold can be canceled. Confirmed purchases require Refund.');
            }
            if (isset($details['RefundAmount'])) {
                throw new LogicException('Only full UPC hold cancellation is supported.');
            }
            $details['upc_cancel_requested'] = true;
            try {
                $this->api->cancel((array) $details);
            } catch (UpcApiException $e) {
                if (\in_array($e->tranCode, ['405', '430', '455'], true)) {
                    unset($details['upc_cancel_requested']);
                }
                throw $e;
            }
            $details['upc_status'] = Api::STATUS_CANCELED;
        } catch (\Throwable $e) {
            // Like other gateways, tell the host that release of the funds is not confirmed.
            throw new PaymentSessionInProgressException($e->getMessage(), previous: $e);
        }
    }

    public function supports($request): bool
    {
        return $request instanceof Cancel && $request->getModel() instanceof \ArrayAccess;
    }
}
