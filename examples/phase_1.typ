// Example letter for phase 1: hands out the personal code.
// Paste it into Settings > Content > Phase 1 generator and adjust the texts.
#let event = "Summer Project Days"
#let accent = rgb("#0FAF7B")
#let price = "{{ price }}"
#let pay-qr = { {{ pay_qr }} }
#let has-payment = pay-qr != none and float(price) > 0
#let step(n) = if has-payment [#n. ]

#set page(paper: "a4", margin: 22mm)
#set text(font: "Inter", size: 10.5pt)
#set par(leading: 0.7em)

#let panel(body) = block(width: 100%, stroke: 0.8pt + luma(200), radius: 6pt, inset: 6mm, breakable: false, body)
#let label(body) = text(size: 8.5pt, fill: luma(110), body)

#text(size: 24pt, weight: "bold")[#event]
#v(-4mm)
#text(size: 13pt, fill: accent, weight: "semibold")[Choose your activities]
#line(length: 100%, stroke: 1.5pt + accent)
#v(2mm)

*{{ name }}* #h(1fr) Class *{{ class }}*

#v(2mm)
Pick your favourite activities online until *{{ end }}*. The more people vote, the more wishes we can
fulfil. If you do not vote, you will be assigned to an activity that still has room.

#v(3mm)
#panel(grid(
  columns: (42mm, 1fr),
  column-gutter: 8mm,
  align: horizon,
  image({{ qr }}, format: "svg", width: 42mm),
  [
    #text(size: 13pt, weight: "bold")[#step(1)Vote]

    Scan the code with your phone. You are logged in right away.

    #label[Your personal code]
    #v(-2mm)
    #text(size: 24pt, weight: "bold", tracking: 2pt)[{{ code }}]
  ],
))

#if has-payment {
  panel(grid(
    columns: (42mm, 1fr),
    column-gutter: 8mm,
    align: horizon,
    image(pay-qr, format: "svg", width: 42mm),
    [
      #text(size: 13pt, weight: "bold")[#step(2)Pay {{ price }} {{ price_suffix }}]

      Scan the code with your banking app, or transfer the amount manually.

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

#v(1fr)
#label[
  The website only knows your code, not your name. Keep this letter and do not share the code.
  Questions? Write to {{ email }}.
]
