<?xml version="1.0" encoding="UTF-8"?>
<!-- slugline/1 script -> research page (XSLT 1.0, runs in PHP's ext-xsl / libxslt).
     Param catalog: path to a catalog view, <catalog><image key url/><source key name/></catalog>. -->
<xsl:stylesheet version="1.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    xmlns:s="https://survos.com/ns/slugline/1"
    exclude-result-prefixes="s">
  <xsl:output method="html" encoding="UTF-8" indent="no"/>
  <xsl:param name="catalog" select="'catalog.xml'"/>
  <xsl:variable name="cat" select="document($catalog)/catalog"/>

  <!-- a source's footnote number: its order of first use in the script -->
  <xsl:key name="cite" match="s:cite" use="@ref"/>
  <xsl:template name="number">
    <xsl:param name="ref"/>
    <xsl:for-each select="key('cite', $ref)[1]">
      <xsl:number level="any" count="s:cite[generate-id() = generate-id(key('cite', @ref)[1])]"/>
    </xsl:for-each>
  </xsl:template>

  <xsl:template match="/s:script">
    <html lang="en">
      <head>
        <meta charset="utf-8"/>
        <title><xsl:value-of select="s:title"/></title>
        <link rel="stylesheet" href="research-page.css"/>
      </head>
      <body>
        <h1><xsl:value-of select="s:title"/></h1>
        <p class="dek"><xsl:value-of select="s:dek"/></p>
        <nav class="toc"><b>Contents</b>
          <ul><xsl:for-each select="s:scene"><li><a href="#{@id}"><xsl:value-of select="@title"/></a></li></xsl:for-each></ul>
        </nav>
        <xsl:apply-templates select="s:scene"/>
        <section class="footnotes">
          <h2>Sources</h2>
          <ol>
            <xsl:for-each select="//s:cite[generate-id() = generate-id(key('cite', @ref)[1])]">
              <xsl:variable name="ref" select="@ref"/>
              <li id="src-{$ref}"><xsl:value-of select="$cat/source[@key = $ref]/@name"/></li>
            </xsl:for-each>
          </ol>
        </section>
        <xsl:apply-templates select="s:note"/>
      </body>
    </html>
  </xsl:template>

  <xsl:template match="s:scene">
    <h2 id="{@id}"><xsl:value-of select="@title"/></h2>
    <xsl:apply-templates select="s:shot | s:line"/>
  </xsl:template>

  <xsl:template match="s:shot">
    <xsl:variable name="img" select="@img"/>
    <figure class="thumb" id="{@id}">
      <img loading="lazy" width="220" alt="" src="{$cat/image[@key = $img]/@url}"/>
      <figcaption><xsl:value-of select="."/></figcaption>
    </figure>
    <xsl:if test="@quote"><blockquote><xsl:value-of select="@quote"/></blockquote></xsl:if>
  </xsl:template>

  <xsl:template match="s:line">
    <dl id="{@id}">
      <dt><xsl:value-of select="@speaker"/><xsl:if test="@ext"> (<xsl:value-of select="@ext"/>)</xsl:if></dt>
      <dd><xsl:apply-templates select="node()"/></dd>
    </dl>
  </xsl:template>

  <xsl:template match="s:say">
    <span class="say" title="read as: {@as}"><xsl:value-of select="."/></span>
  </xsl:template>

  <xsl:template match="s:cite">
    <xsl:variable name="n"><xsl:call-template name="number"><xsl:with-param name="ref" select="@ref"/></xsl:call-template></xsl:variable>
    <sup><a href="#src-{@ref}"><xsl:value-of select="$n"/></a></sup>
  </xsl:template>

  <xsl:template match="s:lower-third">
    <span class="lt"><xsl:for-each select="s:l"><span><xsl:apply-templates/></span></xsl:for-each></span>
  </xsl:template>
  <xsl:template match="s:i"><i><xsl:value-of select="."/></i></xsl:template>

  <xsl:template match="s:note">
    <section class="note"><h2>About the sources</h2><xsl:for-each select="s:p"><p><xsl:value-of select="."/></p></xsl:for-each></section>
  </xsl:template>
</xsl:stylesheet>
