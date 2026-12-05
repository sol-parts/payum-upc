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

use Payum\Core\Request\Authorize;

final class AuthorizeAction extends PurchaseAction
{
    public function supports($request): bool
    {
        return $request instanceof Authorize && $request->getModel() instanceof \ArrayAccess;
    }
}
