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

namespace SolParts\PayumUpc\Action\Api;

use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\ApiAwareTrait;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\Exception\LogicException;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\GatewayAwareInterface;
use Payum\Core\GatewayAwareTrait;
use Payum\Core\Request\Sync;
use SolParts\PayumContracts\Request\Api\DoCapture;
use SolParts\PayumUpc\Api;
use SolParts\PayumUpc\Exception\UpcApiException;

final class DoCaptureAction implements ActionInterface, ApiAwareInterface, GatewayAwareInterface
{
    use ApiAwareTrait;
    use GatewayAwareTrait;

    /** @var Api */
    protected $api;

    public function __construct()
    {
        $this->apiClass = Api::class;
    }

    /** @param DoCapture $request */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);
        $details = ArrayObject::ensureArrayObject($request->getModel());
        if (Api::STATUS_CAPTURED === $details['upc_status']) {
            return;
        }
        if ('1' !== (string) $details['Delay']) {
            throw new LogicException('Only an UPC hold can be captured.');
        }
        if (isset($details['PostauthorizationAmount']) && (string) $details['PostauthorizationAmount'] !== (string) $details['TotalAmount']) {
            throw new LogicException('Only full UPC hold capture is supported.');
        }
        $this->gateway->execute(new Sync($details));
        if (Api::STATUS_CAPTURED === $details->get('upc_status')) {
            return;
        }
        if ($details['upc_capture_requested'] || $details['upc_cancel_requested']) {
            throw new LogicException('An UPC hold operation was already submitted. Reconcile it before retrying.');
        }
        if (Api::STATUS_AUTHORIZED !== $details['upc_status']) {
            throw new LogicException('Only a confirmed UPC hold can be captured.');
        }
        $details['upc_capture_requested'] = true;
        try {
            $this->api->capture((array) $details);
        } catch (UpcApiException $e) {
            if (\in_array($e->tranCode, ['405', '430', '455', '506', '508', '509'], true)) {
                unset($details['upc_capture_requested']);
            } elseif ('507' === $e->tranCode) {
                // Already completed: resolve the original operation, never submit another one.
                $this->gateway->execute(new Sync($details));
                if (Api::STATUS_CAPTURED === $details->getArrayCopy()['upc_status']) {
                    return;
                }
            }
            throw $e;
        }
        $details['upc_status'] = Api::STATUS_CAPTURED;
    }

    public function supports($request): bool
    {
        return $request instanceof DoCapture && $request->getModel() instanceof \ArrayAccess;
    }
}
