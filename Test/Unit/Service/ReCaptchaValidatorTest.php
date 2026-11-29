<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Unit\Service;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Validation\ValidationResult;
use Magento\ReCaptchaUi\Model\CaptchaResponseResolverInterface;
use Magento\ReCaptchaUi\Model\ErrorMessageConfigInterface;
use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
use Magento\ReCaptchaUi\Model\ValidationConfigResolverInterface;
use Magento\ReCaptchaValidationApi\Api\Data\ValidationConfigInterface;
use Magento\ReCaptchaValidationApi\Api\ValidatorInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\HyvaWithoutGraphQl\Exception\ReviewInputException;
use Yireo\HyvaWithoutGraphQl\Service\ReCaptchaValidator;

class ReCaptchaValidatorTest extends TestCase
{
    private const FAILURE_MESSAGE = 'reCAPTCHA verification failed.';

    private IsCaptchaEnabledInterface&MockObject $isCaptchaEnabled;
    private CaptchaResponseResolverInterface&MockObject $captchaResponseResolver;
    private ValidationConfigResolverInterface&MockObject $validationConfigResolver;
    private ValidatorInterface&MockObject $captchaValidator;
    private LoggerInterface&MockObject $logger;
    private RequestInterface&MockObject $request;

    protected function setUp(): void
    {
        $this->isCaptchaEnabled = $this->createMock(IsCaptchaEnabledInterface::class);
        $this->captchaResponseResolver = $this->createMock(CaptchaResponseResolverInterface::class);
        $this->validationConfigResolver = $this->createMock(ValidationConfigResolverInterface::class);
        $this->validationConfigResolver->method('get')
            ->willReturn($this->createMock(ValidationConfigInterface::class));
        $this->captchaValidator = $this->createMock(ValidatorInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->request = $this->createMock(RequestInterface::class);
    }

    public function testDisabledCaptchaSkipsValidation(): void
    {
        $this->isCaptchaEnabled->method('isCaptchaEnabledFor')->with('product_review')->willReturn(false);
        $this->captchaResponseResolver->expects($this->never())->method('resolve');
        $this->captchaValidator->expects($this->never())->method('isValid');

        $this->createValidator()->validate($this->request, 'product_review');
    }

    public function testValidResponsePasses(): void
    {
        $this->isCaptchaEnabled->method('isCaptchaEnabledFor')->willReturn(true);
        $this->captchaResponseResolver->method('resolve')->with($this->request)->willReturn('token');
        $this->captchaValidator->expects($this->once())->method('isValid')
            ->with('token', $this->isInstanceOf(ValidationConfigInterface::class))
            ->willReturn(new ValidationResult([]));
        $this->logger->expects($this->never())->method('error');

        $this->createValidator()->validate($this->request, 'product_review');
    }

    public function testMissingResponseThrowsReviewInputException(): void
    {
        $this->isCaptchaEnabled->method('isCaptchaEnabledFor')->willReturn(true);
        $this->captchaResponseResolver->method('resolve')
            ->willThrowException(new InputException(__('Can not resolve reCAPTCHA parameter.')));
        $this->captchaValidator->expects($this->never())->method('isValid');

        $this->expectException(ReviewInputException::class);
        $this->expectExceptionMessage(self::FAILURE_MESSAGE);

        $this->createValidator()->validate($this->request, 'product_review');
    }

    public function testInvalidResponseLogsErrorsAndThrows(): void
    {
        $this->isCaptchaEnabled->method('isCaptchaEnabledFor')->willReturn(true);
        $this->captchaResponseResolver->method('resolve')->willReturn('token');
        $this->captchaValidator->method('isValid')->willReturn(new ValidationResult([
            'timeout-or-duplicate' => 'Expired',
            'invalid-input-response' => 'Invalid',
        ]));
        $this->logger->expects($this->exactly(2))->method('error')
            ->with('reCAPTCHA form validation error', $this->arrayHasKey('error_code'));

        $this->expectException(ReviewInputException::class);
        $this->expectExceptionMessage(self::FAILURE_MESSAGE);

        $this->createValidator()->validate($this->request, 'product_review');
    }

    private function createValidator(): ReCaptchaValidator
    {
        $errorMessageConfig = $this->createMock(ErrorMessageConfigInterface::class);
        $errorMessageConfig->method('getValidationFailureMessage')->willReturn(self::FAILURE_MESSAGE);

        return new ReCaptchaValidator(
            $this->isCaptchaEnabled,
            $this->captchaResponseResolver,
            $this->validationConfigResolver,
            $this->captchaValidator,
            $errorMessageConfig,
            $this->logger
        );
    }
}
