import React, { useMemo } from "react";
import { createPortal } from "react-dom";


const n = (v) => Number(v) || 0;
const money = (v) => n(v).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtDate = (d) =>
    (d ? new Date(d) : new Date()).toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" }).replace(/ /g, "-");

// Same rules as Cart1 (POS) and the Blade invoice (non-POS)
export function computeInvoiceRows(items = [], { orderType = "pos_invoice", customer } = {}) {
    const isPos = orderType === "pos_invoice";
    const unregistered = String(customer?.is_registered || "").toLowerCase() === "unregistered";

    let exclTotal = 0, taxTotal = 0, furtherTotal = 0, inclTotal = 0;

    const rows = items.filter((c) => !c._optimistic && !c.parent_cart_id && !c.is_accessory).map((raw) => {
        const isPacked = Boolean(raw.packing_id || raw.packing_levels?.length > 0);
        const factor = n(raw.base_qty_factor) || 1;
        const hasPack = isPacked && factor > 1;

        const qty = isPacked && raw.entered_qty != null ? n(raw.entered_qty) : n(raw.quantity);
        const baseQty = isPacked ? qty * factor : qty;
        const price = n(raw.unit_price ?? raw.product?.discounted_price);
        const excl = price * qty;

        const rateText = String((isPos ? raw.product?.pos_sale_tax : raw.product?.rate_of_tax) ?? "0").trim();
        const tax = rateText.endsWith("%") ? excl * (parseFloat(rateText) / 100) : (parseFloat(rateText) || 0) * baseQty;

        const further = !isPos && unregistered && raw.product?.sale_type !== "3rd Schedule Goods" ? excl * 0.04 : 0;
        const incl = excl + tax + further;

        exclTotal += excl; taxTotal += tax; furtherTotal += further; inclTotal += incl;
        return { raw, qty, baseQty, factor, price, excl, tax, further, incl, hasPack };
    });

    return { rows, exclTotal, taxTotal, furtherTotal, inclTotal };
}

export default function InvoicePreview({
    show,
    onClose,
    onConfirm,
    onSaveOnly,
    items = [],
    customer = null,
    customFields = [],
    orderType = "pos_invoice",
    orderDate,
    paid = 0,
    orderDiscount = 0,
    fbrEnabled = false,
    isSubmitting = false,
    confirmText,
    packingInfo = true,
}) {
    const calc = useMemo(
        () => computeInvoiceRows(items, { orderType, customer }),
        [items, orderType, customer]
    );

    if (!show) return null;

    const isPos = orderType === "pos_invoice";
    const grand = calc.inclTotal - n(orderDiscount);
    const due = grand - n(paid);
    const empty = calc.rows.length === 0;
    const showPackQty = packingInfo && calc.rows.some((r) => r.hasPack);
    const colCount = 7 + customFields.length + (isPos ? 0 : 2) + (showPackQty ? 1 : 0);

    return createPortal(
        <>
            <div className="modal-backdrop fade show" style={{ zIndex: 1050 }} />
            <div className="modal d-block" style={{ zIndex: 1055, overflowY: "auto" }} role="dialog" aria-modal="true"
                onClick={(e) => e.target === e.currentTarget && !isSubmitting && onClose?.()}>
                <div className="modal-dialog modal-xl modal-dialog-scrollable">
                    <div className="modal-content">
                        <div className="modal-header py-2">
                            <div>
                                <h5 className="modal-title mb-0">Review order</h5>
                                <small className="text-muted">
                                    {customer?.name ? `${customer.name} · ` : ""}
                                    {fmtDate(orderDate)}
                                </small>
                            </div>
                            <button type="button" className="close" onClick={onClose} disabled={isSubmitting}>
                                <span>&times;</span>
                            </button>
                        </div>

                        <div className="modal-body invoice-preview">
                            <div className="table-responsive">
                                <table className="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>SN</th>
                                            <th>Product</th>
                                            {customFields.map((f) => <th key={f.field_name}>{f.field_label}</th>)}
                                            {!isPos && (
                                                <>
                                                    <th>HS Code</th>
                                                    <th>UOM</th>
                                                </>
                                            )}
                                            {showPackQty && <th className="text-center">Pack Quantity</th>}
                                            <th className="text-center">Quantity</th>
                                            <th className="text-right">Unit price</th>
                                            <th className="text-right">Sales Excl. Tax</th>
                                            <th className="text-right">Sales Tax</th>
                                            <th className="text-right">Sales Incl. Tax</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {empty && (
                                            <tr>
                                                <td colSpan={colCount} className="text-center text-muted py-3">
                                                    Cart is empty
                                                </td>
                                            </tr>
                                        )}
                                        {calc.rows.map((r, i) => {
                                            const p = r.raw.product || {};
                                            const packUnit = r.raw.qty_unit?.short_name || r.raw.qty_unit_short_name || r.raw.qty_unit_name || "";
                                            const baseUnit = p.unit?.short_name || r.raw.base_unit_short_name || r.raw.base_unit_name || "";
                                            return (
                                                <tr key={r.raw.id}>
                                                    <td>{i + 1}</td>
                                                    <td>
                                                        {p.name}
                                                        {r.raw.variation_label && (
                                                            <div className="small text-muted">{r.raw.variation_label}</div>
                                                        )}
                                                    </td>
                                                    {customFields.map((f) => (
                                                        <td key={f.field_name}>
                                                            {r.raw.custom_fields?.[f.field_name] ?? "—"}
                                                        </td>
                                                    ))}
                                                    {!isPos && (
                                                        <>
                                                            <td>{r.raw.hsCode ?? p.hsCode ?? "—"}</td>
                                                            <td>{r.raw.uom ?? p.uom ?? "—"}</td>
                                                        </>
                                                    )}
                                                    {showPackQty && (
                                                        <td className="text-center">
                                                            {r.hasPack ? (
                                                                <>
                                                                    {r.qty} <small>{packUnit}</small>
                                                                </>
                                                            ) : (
                                                                "-"
                                                            )}
                                                        </td>
                                                    )}
                                                    <td className="text-center">
                                                        {r.baseQty} <small>{baseUnit}</small>
                                                    </td>
                                                    <td className="text-right">{money(r.price)}</td>
                                                    <td className="text-right">{money(r.excl)}</td>
                                                    <td className="text-right">{money(r.tax)}</td>
                                                    <td className="text-right">{money(r.incl)}</td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            <div className="row">
                                <div className="col-md-6">
                                </div>
                                <div className="col-md-6">
                                    <table className="table mb-0">
                                        <tbody>
                                            <Row label="Sales Excl. Tax:" value={money(calc.exclTotal)} />
                                            <Row label="Sales tax:" value={money(calc.taxTotal)} />
                                            {!isPos && (
                                                <Row label="Further tax:" value={money(calc.furtherTotal)} />
                                            )}
                                            {n(orderDiscount) > 0 && (
                                                <Row label="Discount:" value={`- ${money(orderDiscount)}`} />
                                            )}
                                            <Row label="Sales Incl. Tax:" value={money(grand)} bold />
                                            <Row label="Paid:" value={money(paid)} />
                                            <Row label="Due:" value={money(due)} />
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>


                        <div className="modal-footer invoice-preview-footer">
                            <div className="invoice-preview-actions">

                                <button type="button" className="cb-btn cb-deny" onClick={onClose} disabled={isSubmitting}>
                                    <i className="fas fa-times"></i><span>Back to cart</span>
                                </button>

                                {fbrEnabled && onSaveOnly && (
                                    <button type="button" className="cb-btn cb-extra" onClick={onSaveOnly}
                                        disabled={isSubmitting || empty}>
                                        <i className="fas fa-save"></i><span>Save only</span>
                                    </button>
                                )}

                                <button type="button" className="cb-btn cb-confirm" onClick={onConfirm} disabled={isSubmitting || empty}>
                                    <i className={`fas ${fbrEnabled ? "fa-paper-plane" : "fa-check"}`}></i>
                                    <span>
                                        {isSubmitting ? "Processing..." : confirmText || (fbrEnabled ? "Send to FBR" : "Create")}
                                    </span>
                                </button>

                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </>,
        document.body
    );
}

const Row = ({ label, value, bold }) => (
    <tr>
        <th style={{ width: "50%", fontWeight: 700 }}>{label}</th>
        <td className="text-right" style={{ fontWeight: bold ? 700 : 400 }}>{value}</td>
    </tr>
);