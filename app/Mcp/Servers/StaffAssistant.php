<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CustomerOverview;
use App\Mcp\Tools\FindCustomer;
use App\Mcp\Tools\OpenInvoices;
use App\Mcp\Tools\RevenueOverview;
use App\Mcp\Tools\SearchCourses;
use App\Mcp\Tools\TicketSummary;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The staff AI assistant (MCP). A staff member connects an AI client (e.g. Claude Code or Claude Desktop) with
 * their own token and asks questions such as "did Jos pay his invoice?". Every tool is read-only and only
 * listed for the roles that may see that data. See docs/mcp.md.
 */
#[Name('LoopCasts staff assistant')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
    You help the LoopCasts staff answer questions about customers, invoices, payments, revenue, the support queue and the courses.
    All tools are read-only: you cannot change, send or delete anything. If someone asks you to, tell them where to do it in the staff panel (/admin).
    To answer a question about a customer, use find_customer first, then customer_overview with the id. If several customers match, ask which one.
    E-mail addresses are masked on purpose; never try to guess them.
    If a tool says the role does not give access, say so; do not try another way around it.
    Answer in the language of the question, and give dates as DD/MM/YYYY and amounts in euro.
    TXT)]
class StaffAssistant extends Server
{
    protected array $tools = [
        FindCustomer::class,
        CustomerOverview::class,
        OpenInvoices::class,
        RevenueOverview::class,
        TicketSummary::class,
        SearchCourses::class,
    ];
}
