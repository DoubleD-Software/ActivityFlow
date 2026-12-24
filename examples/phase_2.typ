// Example letter for phase 2: assigned activity, payment and a slip to hand back.
// Paste it into Settings > Content > Phase 2 generator and adjust the texts.
#let event = "Summer Project Days"
#let accent = rgb("#0FAF7B")
#let price = "{{ price }}"
#let pay-qr = { {{ pay_qr }} }
#let has-payment = pay-qr != none and float(price) > 0

#set page(paper: "a4", margin: 22mm)
#set text(font: "Inter", size: 10.5pt)
#set par(leading: 0.7em)

#let panel(body) = block(width: 100%, stroke: 0.8pt + luma(200), radius: 6pt, inset: 6mm, breakable: false, body)
#let label(body) = text(size: 8.5pt, fill: luma(110), body)
#let sign(body) = stack(spacing: 2mm, line(length: 100%, stroke: 0.6pt), label(body))

#text(size: 24pt, weight: "bold")[#event]
#v(-4mm)
#text(size: 13pt, fill: accent, weight: "semibold")[Your activity]
#line(length: 100%, stroke: 1.5pt + accent)
#v(2mm)

*{{ name }}* #h(1fr) Class *{{ class }}*

#v(2mm)
#panel[
  #label[You have been assigned to]
  #v(-2mm)
  #text(size: 18pt, weight: "bold")[{{ activity }}]

  {{ description }}

  {{ terms }}
]

#if has-payment {
  panel(grid(
    columns: (34mm, 1fr),
    column-gutter: 8mm,
    align: horizon,
    image(pay-qr, format: "svg", width: 34mm),
    [
      #text(size: 13pt, weight: "bold")[Please pay {{ price }} {{ price_suffix }} by {{ end }}]

      #set text(size: 9.5pt)
      #grid(
        columns: (auto, 1fr),
        column-gutter: 5mm,
        row-gutter: 2.6mm,
        label[Recipient], [{{ account_holder }}],
        label[IBAN], [{{ iban }}],
        label[BIC], [{{ bic }}],
        label[Reference], [*{{ code }}*],
      )
    ],
  ))
}

#label[Questions? Write to {{ email }}.]

#v(1fr)
#line(length: 100%, stroke: (paint: luma(120), thickness: 0.8pt, dash: "dashed"))
#v(2mm)
#grid(
  columns: (1fr, 62mm),
  column-gutter: 8mm,
  [
    #text(size: 13pt, weight: "bold")[Consent form]

    Please return this slip by *{{ end }}*.

    *{{ name }}*, class {{ class }}, may take part in *{{ activity }}*.
  ],
  align(center)[
    #image({{ id_barcode }}, format: "svg", width: 62mm, height: 18mm, fit: "stretch")
    #v(-2mm)
    #text(size: 10pt, tracking: 2pt, weight: "semibold")[{{ code }}]
  ],
)
#v(14mm)
#grid(
  columns: (1fr, 2fr),
  column-gutter: 8mm,
  sign[Date],
  sign[Signature of a parent or guardian],
)
