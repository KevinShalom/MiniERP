<?php

namespace App\Mail;

use App\Models\Sale;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Envía la cotización (borrador) o la pre-factura (confirmada) en PDF al cliente. */
class SaleDocumentMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Sale $sale) {}

    public function documentName(): string
    {
        return $this->sale->isDraft() ? 'Cotización COT-'.str_pad((string) $this->sale->id, 6, '0', STR_PAD_LEFT) : 'Factura '.$this->sale->folio;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->documentName().' · '.config('minierp.emisor.nombre'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.sale-document', with: ['documentName' => $this->documentName()]);
    }

    public function attachments(): array
    {
        $sale = $this->sale->load(['customer', 'items.product', 'payments']);

        return [
            Attachment::fromData(
                fn () => Pdf::loadView('documents.sale-pdf', ['sale' => $sale, 'emisor' => config('minierp.emisor')])->output(),
                str_replace(' ', '-', $this->documentName()).'.pdf'
            )->withMime('application/pdf'),
        ];
    }
}
